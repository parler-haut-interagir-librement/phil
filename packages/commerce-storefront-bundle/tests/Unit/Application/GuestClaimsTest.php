<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\CommerceStorefrontBundle\Application\ClaimLink;
use Phil\CommerceStorefrontBundle\Application\Contract\ClaimLinks;
use Phil\CommerceStorefrontBundle\Application\Contract\ClaimLinkSender;
use Phil\CommerceStorefrontBundle\Application\Contract\UnitOfWork;
use Phil\CommerceStorefrontBundle\Application\GuestClaims;
use Phil\CommerceStorefrontBundle\Domain\Model\Checkout;
use Phil\CommerceStorefrontBundle\Domain\Repository\CheckoutRepository;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\EmailAddress;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\ShippingAddress;
use Phil\CommerceStorefrontBundle\Tests\Unit\Fixture\InMemoryCommerce;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SensitiveParameter;

/**
 * A claim interrupted at any step is finished by the same customer with the same link, and by no other. A checkout is
 * stored by a commit only, as a database does: a commit that fails leaves the one stored before.
 */
#[CoversClass(GuestClaims::class)]
final class GuestClaimsTest extends TestCase implements CheckoutRepository, ClaimLinks, UnitOfWork
{
    private const string TOKEN = 'token-1';

    private InMemoryCommerce $commerce;

    private Checkout $stored;

    private ?Checkout $loaded = null;

    private bool $commitFails = false;

    private bool $consumeFails = false;

    private bool $expired = false;

    private ?DateTimeImmutable $expiresAt = null;

    private ?string $url = null;

    /** @var list<string> what `reissue()` was asked */
    private array $reissued = [];

    /** @var list<string> */
    private array $consumedBy = [];

    #[Override]
    protected function setUp(): void
    {
        $this->commerce = new InMemoryCommerce();
        $this->commerce->placed();

        $this->stored = Checkout::start('SHOP-1', $this->commerce->now);
        $this->stored->describe(EmailAddress::of('buyer@example.com'), ShippingAddress::of('Ada Lovelace', '1 Main Street', '', 'Montreal', 'QC', 'H2X 1Y4', 'CA'), false);
        $this->stored->place('a-key-of-sixteen-or-more', 'offline', $this->commerce->now);
    }

    public function testACommitThatFailsLeavesTheLinkToTryAgain(): void
    {
        $this->commitFails = true;

        try {
            $this->claims()->claim(self::TOKEN, 'ada');
            self::fail('The commit should have failed.');
        } catch (RuntimeException) {
            self::assertNull($this->stored->claimedBy());
            self::assertSame([], $this->consumedBy, 'The link is not used before the order has its customer.');
        }

        $this->commitFails = false;

        self::assertSame('SHOP-1', $this->claims()->claim(self::TOKEN, 'ada'));
        self::assertSame('ada', $this->stored->claimedBy());
        self::assertEquals($this->commerce->now, $this->stored->claimedAt());
        self::assertSame(['ada'], $this->consumedBy);
    }

    public function testTheSameCustomerFinishesAClaimWhoseLinkWasNotUsed(): void
    {
        $this->consumeFails = true;

        try {
            $this->claims()->claim(self::TOKEN, 'ada');
            self::fail('The link should not have been used.');
        } catch (RuntimeException) {
            self::assertSame('ada', $this->stored->claimedBy());
        }

        $this->consumeFails = false;

        self::assertNull($this->claims()->claim(self::TOKEN, 'linus'));
        self::assertSame([], $this->consumedBy);
        self::assertSame('SHOP-1', $this->claims()->claim(self::TOKEN, 'ada'));
        self::assertSame(['ada'], $this->consumedBy);
        self::assertSame('SHOP-1', $this->claims()->claim(self::TOKEN, 'ada'), 'A used link answers its customer again.');
        self::assertSame('ada', $this->stored->claimedBy());
    }

    public function testALinkThatOpensNothingOrAnOrderWithACustomerIsNotClaimed(): void
    {
        self::assertNull($this->claims()->claim('another token', 'ada'));

        $this->expired = true;
        self::assertNull($this->claims()->claim(self::TOKEN, 'ada'));
        $this->expired = false;

        $order = $this->commerce->cart();
        $order->assignCustomer('grace');
        $order->place($this->commerce->now);
        self::assertNull($this->claims()->claim(self::TOKEN, 'ada'));

        $this->commerce->orders = [];
        self::assertNull($this->claims()->claim(self::TOKEN, 'ada'));
        self::assertNull($this->stored->claimedBy());
    }

    public function testALinkIsGoodForAWeek(): void
    {
        self::assertFalse($this->claims()->send('SHOP-1'), 'No link is issued for an order sent one already.');
        self::assertEquals(new DateTimeImmutable('2026-12-15 20:00:00 UTC'), $this->expiresAt);
    }

    public function testALinkIsSentOnlyForAGuestOrderPlacedWithAnAddress(): void
    {
        $this->url = 'https://shop.example/claim/1';
        $this->commerce->placed('SHOP-2');
        self::assertFalse($this->claims()->send('SHOP-2'), 'The order has no checkout.');

        $placed = $this->commerce->orders;
        $this->commerce->orders = [];
        self::assertFalse($this->claims()->send('SHOP-1'), 'There is no order.');

        $order = $this->commerce->cart();
        self::assertFalse($this->claims()->send('SHOP-1'), 'The order is a cart.');

        $order->assignCustomer('grace');
        $order->place($this->commerce->now);
        self::assertFalse($this->claims()->send('SHOP-1'), 'The order has a customer.');

        $this->commerce->orders = $placed;
        $guest = clone $this->stored;
        $this->stored->claim('ada', $this->commerce->now);
        self::assertFalse($this->claims()->send('SHOP-1'), 'The order is claimed.');
        self::assertNull($this->expiresAt);

        $this->stored = $guest;
        $sender = $this->createMock(ClaimLinkSender::class);
        $sender->expects($this->once())->method('send')->with($guest->email(), 'https://shop.example/claim/1', 'SHOP-1', 'fr');
        self::assertTrue($this->claims($sender)->send('SHOP-1', 'fr'));
        self::assertEquals($this->commerce->now, $this->stored->claimSentAt());
        self::assertFalse($this->claims($sender)->send('SHOP-1', 'fr'), 'A message handled twice sends one link.');
        self::assertSame([], $this->reissued);
    }

    public function testALinkThatCouldNotBeSentIsSentByTheNextTry(): void
    {
        $this->url = 'https://shop.example/claim/1';
        $sent = [];
        $sender = $this->createMock(ClaimLinkSender::class);
        $sender->expects($this->exactly(2))->method('send')->willReturnCallback(static function (EmailAddress $to, string $url) use (&$sent): void {
            $sent[] = $url;

            if (1 === \count($sent)) {
                throw new RuntimeException('The mail server is out of reach.');
            }
        });

        try {
            $this->claims($sender)->send('SHOP-1');
            self::fail('The failure is thrown, for the message to be tried again.');
        } catch (RuntimeException) {
            self::assertSame('claim-1', $this->stored->claimLink(), 'The link is kept before it is sent.');
            self::assertNull($this->stored->claimSentAt());
        }

        self::assertTrue($this->claims($sender)->send('SHOP-1'));
        self::assertSame(['https://shop.example/claim/1', 'https://shop.example/claim/again'], $sent);
        self::assertSame(['claim-1'], $this->reissued);
        self::assertFalse($this->claims($sender)->send('SHOP-1'));
    }

    public function testNoDeadLinkIsSentOnceTheClaimExpiredBetweenTwoTries(): void
    {
        $this->stored->keepClaimLink('claim-1');
        $this->expired = true;
        $sender = $this->createMock(ClaimLinkSender::class);
        $sender->expects($this->never())->method('send');

        self::assertFalse($this->claims($sender)->send('SHOP-1'));
        self::assertNull($this->stored->claimSentAt());
    }

    #[Override]
    public function find(string $orderNumber): ?Checkout
    {
        return $this->loaded = 'SHOP-1' === $orderNumber ? clone $this->stored : null;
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

    #[Override]
    public function transactional(callable $work): mixed
    {
        $result = $work();
        $this->commit();

        return $result;
    }

    #[Override]
    public function commit(): void
    {
        if ($this->commitFails) {
            throw new RuntimeException('The database is out of reach.');
        }

        $this->stored = $this->loaded ?? $this->stored;
    }

    #[Override]
    public function issue(string $orderNumber, DateTimeImmutable $expiresAt): ?ClaimLink
    {
        $this->expiresAt = $expiresAt;
        $url = $this->url;
        $this->url = null;

        return null === $url ? null : new ClaimLink('claim-1', $url);
    }

    #[Override]
    public function reissue(string $id): ?ClaimLink
    {
        $this->reissued[] = $id;

        return $this->expired ? null : new ClaimLink($id, 'https://shop.example/claim/again');
    }

    #[Override]
    public function orderOf(#[SensitiveParameter] string $token): ?string
    {
        return self::TOKEN === $token && !$this->expired ? 'SHOP-1' : null;
    }

    #[Override]
    public function consume(#[SensitiveParameter] string $token, string $customer): ?string
    {
        if ($this->consumeFails) {
            throw new RuntimeException('The links are out of reach.');
        }

        if ([] !== $this->consumedBy) {
            return null;
        }

        $this->consumedBy[] = $customer;

        return 'SHOP-1';
    }

    private function claims(?ClaimLinkSender $sender = null): GuestClaims
    {
        return new GuestClaims($this, $sender ?? self::createStub(ClaimLinkSender::class), $this, $this->commerce, $this, $this->commerce);
    }
}
