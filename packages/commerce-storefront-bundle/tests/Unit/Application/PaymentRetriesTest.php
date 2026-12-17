<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Application\PaymentLinks;
use Phil\CommerceBundle\Application\PaymentMethods;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceStorefrontBundle\Application\CheckoutFlow;
use Phil\CommerceStorefrontBundle\Application\Contract\CustomerAccounts;
use Phil\CommerceStorefrontBundle\Application\Contract\DeliveryOptionSource;
use Phil\CommerceStorefrontBundle\Application\Contract\TaxZones;
use Phil\CommerceStorefrontBundle\Application\PaymentRetries;
use Phil\CommerceStorefrontBundle\Domain\Exception\StorefrontRefused;
use Phil\CommerceStorefrontBundle\Domain\Model\Checkout;
use Phil\CommerceStorefrontBundle\Domain\Repository\CheckoutRepository;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\EmailAddress;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\ShippingAddress;
use Phil\CommerceStorefrontBundle\Tests\Unit\Fixture\InMemoryCommerce;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Paying an order again through the core's payment links: only an order that owes, one link of the storefront open at
 * a time, a token that opens nothing alike whatever the reason, and a payment of what is left by a method offered.
 */
#[CoversClass(PaymentRetries::class)]
final class PaymentRetriesTest extends TestCase
{
    private InMemoryCommerce $commerce;

    #[Override]
    protected function setUp(): void
    {
        $this->commerce = new InMemoryCommerce();
    }

    public function testOnlyAPlacedOrderThatOwesIsPaidAgain(): void
    {
        $retries = $this->retries();
        self::assertFalse($retries->owes($this->commerce->cart('SHOP-2')), 'A cart owes nothing yet.');

        $order = $this->commerce->placed();
        self::assertTrue($retries->owes($order));

        $this->payments()->start($order, 'redirect', $this->commerce->now);
        self::assertFalse($retries->owes($order), 'A payment under way covers what the order owes.');

        try {
            $retries->link($order);
            self::fail('An order that owes nothing should get no link.');
        } catch (StorefrontRefused) {
            self::assertSame([], $this->commerce->links);
            self::assertSame(0, $this->commerce->commits);
        }
    }

    public function testANewLinkRevokesTheLinksStillOpenAndIsCommitted(): void
    {
        $order = $this->commerce->placed();
        $retries = $this->retries();

        $first = $retries->link($order);
        self::assertSame($order, $retries->open($first));
        self::assertSame(1, $this->commerce->commits);

        $this->commerce->now = new DateTimeImmutable('2026-12-08 21:00:00 UTC');
        $second = $retries->link($order);

        self::assertNotSame($first, $second);
        self::assertNull($retries->open($first), 'The link asked before no longer opens the order.');
        self::assertSame($order, $retries->open($second));
        self::assertEquals($this->commerce->now, $this->commerce->links[0]->revokedAt());
        self::assertEquals(new DateTimeImmutable('2026-12-11 21:00:00 UTC'), $this->commerce->links[1]->expiresAt, "The core's hours, 72 by default.");
        self::assertSame(2, $this->commerce->commits);
    }

    public function testATokenOpensNothingOnceExpiredOrUnknown(): void
    {
        $retries = $this->retries();
        $token = $retries->link($this->commerce->placed());

        self::assertNull($retries->open('unknown'));
        $this->commerce->now = new DateTimeImmutable('2026-12-12 00:00:00 UTC');
        self::assertNull($retries->open($token));
    }

    public function testThePaymentIsWhatTheOrderLacksByAnOfferedMethod(): void
    {
        $order = $this->commerce->placed();
        $retries = $this->retries();
        $token = $retries->link($order);

        $start = $retries->pay($token, 'redirect');

        self::assertStringStartsWith('https://pay.example/', (string) $start->redirectUrl);
        $payments = $this->commerce->payments->forOrder('SHOP-1');
        self::assertCount(1, $payments);
        self::assertTrue($payments[0]->amount->equals(InMemoryCommerce::cad(1200)));
        self::assertSame(2, $this->commerce->commits, 'The link, then the payment.');
        self::assertNull($retries->open($token), 'Once a payment covers the order, the link opens nothing.');
    }

    public function testAPaymentIsRefusedWithoutAnOpenLinkAMethodOfferedOrAProcessorThatAnswers(): void
    {
        $retries = $this->retries();
        $token = $retries->link($this->commerce->placed());

        foreach ([['unknown', 'redirect'], [$token, 'inline'], [$token, 'cheque'], [$token, 'gone'], [$token, 'refused'], [$token, 'down']] as [$tried, $method]) {
            try {
                $retries->pay($tried, $method);
                self::fail(\sprintf('A payment by %s should have been refused.', $method));
            } catch (StorefrontRefused) {
                self::assertSame([], $this->commerce->payments->forOrder('SHOP-1'));
                self::assertSame(1, $this->commerce->commits, 'A refused payment commits nothing.');
            }
        }
    }

    private function retries(): PaymentRetries
    {
        return new PaymentRetries(
            new PaymentLinks($this->commerce, $this->commerce, $this->payments()),
            $this->payments(),
            $this->flow(),
            $this->commerce,
            $this->commerce,
        );
    }

    private function payments(): Payments
    {
        return new Payments([$this->commerce->gateway], $this->commerce->payments);
    }

    /**
     * The checkout, for the methods it offers: those configured that the core accepts — `gone` is not —, and never
     * `inline`, which the processor takes but the store does not offer.
     */
    private function flow(): CheckoutFlow
    {
        return new CheckoutFlow(
            new class implements CheckoutRepository {
                #[Override]
                public function find(string $orderNumber): ?Checkout
                {
                    return null;
                }

                #[Override]
                public function add(Checkout $checkout): void
                {
                }

                #[Override]
                public function placedBefore(DateTimeImmutable $before, int $limit): array
                {
                    return [];
                }
            },
            new OrderModifier([], [], []),
            $this->payments(),
            new class implements DeliveryOptionSource {
                #[Override]
                public function for(Order $order): array
                {
                    return [];
                }
            },
            new class implements TaxZones {
                #[Override]
                public function zoneOf(ShippingAddress $address): ?string
                {
                    return null;
                }
            },
            new class implements CustomerAccounts {
                #[Override]
                public function customerOf(string $userIdentifier): ?string
                {
                    return null;
                }

                #[Override]
                public function registers(): bool
                {
                    return false;
                }

                #[Override]
                public function register(EmailAddress $email, ShippingAddress $address): string
                {
                    return 'nobody';
                }
            },
            $this->commerce,
            $this->commerce,
            ['redirect', 'offline', 'refused', 'down', 'gone'],
            new PaymentMethods([$this->commerce->gateway]),
        );
    }
}
