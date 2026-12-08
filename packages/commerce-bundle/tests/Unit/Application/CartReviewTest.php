<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Application;

use ArrayObject;
use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Application\OrderLifecycle;
use Phil\CommerceBundle\Application\OrderMarkingStore;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Application\OrderWorkflow;
use Phil\CommerceBundle\Application\PaymentMethods;
use Phil\CommerceBundle\Application\Port\OrderProcessor;
use Phil\CommerceBundle\Application\Port\SellableAvailability;
use Phil\CommerceBundle\Application\Port\SellableResolver;
use Phil\CommerceBundle\Application\Port\UnitPriceResolver;
use Phil\CommerceBundle\Domain\Channel\Offer;
use Phil\CommerceBundle\Domain\Channel\Visibility;
use Phil\CommerceBundle\Domain\Exception\OrderLocked;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\CartIssueKind;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\ValueObject\CartIssue;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceBundle\Tests\Unit\Support\FakeGateway;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * The issues a review keeps on a cart — a price changed, a line no longer sold, a payment method withdrawn — and the
 * placing they block.
 */
#[CoversClass(OrderModifier::class)]
#[CoversClass(PaymentMethods::class)]
#[CoversClass(OrderLocked::class)]
final class CartReviewTest extends TestCase
{
    /** @var ArrayObject<string, int> id → price in cents; a missing id is withdrawn */
    private ArrayObject $prices;

    /** @var ArrayObject<string, bool> id → orderable */
    private ArrayObject $orderable;

    /** @var ArrayObject<int, string> */
    private ArrayObject $processed;

    #[Override]
    protected function setUp(): void
    {
        $this->prices = new ArrayObject(['dice' => 1_000, 'mat' => 3_000]);
        $this->orderable = new ArrayObject(['dice' => true, 'mat' => true]);
        $this->processed = new ArrayObject();
    }

    public function testACartReviewedUnchangedHasNoIssue(): void
    {
        $order = $this->cart();

        self::assertSame([], $this->modifier()->review($order, $this->now()));
        self::assertCount(1, $this->processed);
    }

    public function testANewPriceIsTakenAndKeptAsAnIssueUntilAcknowledged(): void
    {
        $order = $this->cart();
        $this->prices['dice'] = 1_200;

        $issues = $this->modifier()->review($order, $this->now());

        self::assertEquals([CartIssue::priceChanged($this->dice(), $this->cad(1_000), $this->cad(1_200))], $issues);
        self::assertSame(1_200, $order->line($this->dice())?->unitPrice->minorUnits);

        // Reviewed again at the same new price, the issue stays as it was: the buyer has not acknowledged it.
        self::assertEquals($issues, $this->modifier()->review($order, $this->now()));

        $order->acknowledgePriceChanges();

        self::assertSame([], $this->modifier()->review($order, $this->now()));
    }

    public function testAPriceThatChangesTwiceKeepsThePriceTheBuyerSawFirst(): void
    {
        $order = $this->cart();
        $modifier = $this->modifier();
        $this->prices['dice'] = 1_200;
        $modifier->review($order, $this->now());
        $this->prices['dice'] = 900;

        self::assertEquals([CartIssue::priceChanged($this->dice(), $this->cad(1_000), $this->cad(900))], $modifier->review($order, $this->now()));

        $this->prices['dice'] = 1_000;

        self::assertSame([], $modifier->review($order, $this->now()));
        self::assertSame(1_000, $order->line($this->dice())?->unitPrice->minorUnits);
    }

    public function testALineNoLongerSoldKeepsAnIssueUntilRemovedOrSoldAgain(): void
    {
        $order = $this->cart();
        $modifier = $this->modifier();
        $this->orderable['dice'] = false;
        unset($this->prices['mat']);

        self::assertEquals([CartIssue::unavailable($this->dice()), CartIssue::unavailable($this->mat())], $modifier->review($order, $this->now()));

        $this->orderable['dice'] = true;
        $modifier->remove($order, $this->mat());

        self::assertSame([], $modifier->review($order, $this->now()));
    }

    public function testAMethodWithdrawnKeepsAnIssueUntilAcceptedAgainOrReplaced(): void
    {
        $order = $this->cart();
        $order->choosePaymentMethod('bitcoin');

        $modifier = $this->modifier();

        self::assertEquals([CartIssue::paymentMethodWithdrawn('bitcoin')], $modifier->review($order, $this->now()));
        self::assertEquals([CartIssue::paymentMethodWithdrawn('bitcoin')], $modifier->review($order, $this->now()));

        $order->choosePaymentMethod('card');

        self::assertSame([], $order->issues());
        self::assertSame([], $modifier->review($order, $this->now()));

        $order->choosePaymentMethod('cash');

        self::assertSame([], $modifier->review($order, $this->now()));

        $order->raise(CartIssue::paymentMethodWithdrawn('cash'));

        self::assertSame([], $modifier->review($order, $this->now()));
    }

    public function testALineOfATypeNoResolverSellsIsLeftAsTheApplicationPricedIt(): void
    {
        $order = Order::open('1', Currency::of('CAD'));
        $custom = SellableReference::of('custom', 'engraving');
        $order->add(Sellable::of($custom, 'Engraving', $this->cad(1_500), 'services'), 1, $this->cad(1_500));
        $order->add(Sellable::of($this->dice(), 'Dice', $this->cad(1_000), 'goods'), 2, $this->cad(1_000));
        $this->prices['dice'] = 1_200;

        self::assertEquals([CartIssue::priceChanged($this->dice(), $this->cad(1_000), $this->cad(1_200))], $this->modifier()->review($order, $this->now()));
        self::assertSame(1_500, $order->line($custom)?->unitPrice->minorUnits);
    }

    public function testWithoutTheMethodsAcceptedTheMethodChosenIsNotReviewed(): void
    {
        $order = $this->cart();
        $order->choosePaymentMethod('bitcoin');

        self::assertSame([], new OrderModifier([$this->sellables()], [$this->priceList()], [])->review($order, $this->now()));
    }

    public function testACartWithIssuesIsNotPlacedAndKeepsThem(): void
    {
        $order = $this->cart();
        $order->choosePaymentMethod('bitcoin');
        $this->prices['dice'] = 1_200;
        $this->orderable['mat'] = false;

        try {
            $this->modifier()->place($order, new DateTimeImmutable('2026-12-08T15:00:00Z'));
            self::fail('A cart with issues is placed.');
        } catch (OrderLocked $orderLocked) {
            self::assertSame('The order 1 has 3 issue(s) left — price_changed, unavailable, payment_method_withdrawn —: resolve them before it is quoted or placed.', $orderLocked->getMessage());
        }

        self::assertSame(OrderState::Cart, $order->state());
        self::assertSame([CartIssueKind::PriceChanged, CartIssueKind::Unavailable, CartIssueKind::PaymentMethodWithdrawn], array_map(static fn (CartIssue $issue): CartIssueKind => $issue->kind, $order->issues()));
    }

    public function testACartWithIssuesNeverReachesTheWorkflow(): void
    {
        $guards = new ArrayObject();
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener('workflow.phil_commerce_order.guard', static function () use ($guards): void {
            $guards->append('guard');
        });
        $lifecycle = new OrderLifecycle(OrderWorkflow::create(new OrderMarkingStore(), $dispatcher));
        $modifier = new OrderModifier([$this->sellables()], [$this->priceList()], [], lifecycle: $lifecycle);
        $order = $this->cart();
        $this->prices['dice'] = 1_200;

        try {
            $modifier->place($order, new DateTimeImmutable('2026-12-08T15:00:00Z'));
            self::fail('A cart with issues is placed.');
        } catch (OrderLocked) {
        }

        self::assertCount(0, $guards);

        $order->acknowledgePriceChanges();
        $modifier->place($order, new DateTimeImmutable('2026-12-08T15:01:00Z'));

        self::assertNotCount(0, $guards, 'The workflow guards a cart it places.');
        self::assertSame(OrderState::Placed, $order->state());
    }

    public function testACartIsPlacedOnceItsIssuesAreResolved(): void
    {
        $order = $this->cart();
        $modifier = $this->modifier();
        $this->prices['dice'] = 1_200;

        try {
            $modifier->place($order, new DateTimeImmutable('2026-12-08T15:00:00Z'));
        } catch (OrderLocked) {
        }

        $order->acknowledgePriceChanges();
        $modifier->place($order, new DateTimeImmutable('2026-12-08T15:01:00Z'));

        self::assertSame(OrderState::Placed, $order->state());
        self::assertSame(5_400, $order->total()->minorUnits);
    }

    public function testThePriceIsAskedForTheLineAtTheMomentOfTheReviewForTheOrdersAudience(): void
    {
        $requests = new ArrayObject();
        $order = $this->cart();
        $order->changeChannel('store');
        $order->changeCustomerGroup('members');

        $resolver = new readonly class($requests) implements UnitPriceResolver {
            /** @param ArrayObject<int, PricingContext> $requests */
            public function __construct(private ArrayObject $requests)
            {
            }

            #[Override]
            public function priceFor(Sellable $sellable, PricingContext $context): ?Money
            {
                $this->requests->append($context);

                return null;
            }
        };

        new OrderModifier([$this->sellables()], [$resolver], [])->place($order, new DateTimeImmutable('2026-12-08T15:00:00Z'));

        self::assertEquals([
            PricingContext::of(2, new DateTimeImmutable('2026-12-08T15:00:00Z'), 'members', 'store'),
            PricingContext::of(1, new DateTimeImmutable('2026-12-08T15:00:00Z'), 'members', 'store'),
        ], $requests->getArrayCopy());
    }

    public function testTheMethodsAcceptedAreTheGatewaysAndTheOfflineMethods(): void
    {
        $methods = new PaymentMethods([new FakeGateway('card'), new FakeGateway('interac')], ['cash']);

        self::assertTrue($methods->accepts('card'));
        self::assertTrue($methods->accepts('interac'));
        self::assertTrue($methods->accepts('cash'));
        self::assertFalse($methods->accepts('bitcoin'));
        self::assertFalse(new PaymentMethods([])->accepts('card'));
    }

    private function modifier(): OrderModifier
    {
        $counter = new readonly class($this->processed) implements OrderProcessor {
            /** @param ArrayObject<int, string> $processed */
            public function __construct(private ArrayObject $processed)
            {
            }

            #[Override]
            public function process(Order $order): void
            {
                $this->processed->append($order->number);
            }
        };
        $availability = new readonly class($this->orderable) implements SellableAvailability {
            /** @param ArrayObject<string, bool> $orderable */
            public function __construct(private ArrayObject $orderable)
            {
            }

            #[Override]
            public function offerThrough(SellableReference $reference, ?string $channel): Offer
            {
                return Offer::of(Visibility::Listed, $this->orderable[$reference->id] ?? true);
            }
        };

        return new OrderModifier([$this->sellables()], [$this->priceList()], [$counter], [$availability], paymentMethods: new PaymentMethods([new FakeGateway('card')], ['cash']));
    }

    private function sellables(): SellableResolver
    {
        return new readonly class($this->prices) implements SellableResolver {
            /** @param ArrayObject<string, int> $prices */
            public function __construct(private ArrayObject $prices)
            {
            }

            #[Override]
            public function supports(string $type): bool
            {
                return 'product' === $type;
            }

            #[Override]
            public function resolve(SellableReference $reference): ?Sellable
            {
                return isset($this->prices[$reference->id]) ? Sellable::of($reference, ucfirst($reference->id), Money::of($this->prices[$reference->id], Currency::of('CAD')), 'goods') : null;
            }
        };
    }

    /**
     * The current prices, as a price book would give them; none for a withdrawn sellable.
     */
    private function priceList(): UnitPriceResolver
    {
        return new readonly class($this->prices) implements UnitPriceResolver {
            /** @param ArrayObject<string, int> $prices */
            public function __construct(private ArrayObject $prices)
            {
            }

            #[Override]
            public function priceFor(Sellable $sellable, PricingContext $context): ?Money
            {
                return isset($this->prices[$sellable->reference->id]) ? Money::of($this->prices[$sellable->reference->id], Currency::of('CAD')) : null;
            }
        };
    }

    private function cart(): Order
    {
        $order = Order::open('1', Currency::of('CAD'));
        $order->add(Sellable::of($this->dice(), 'Dice', $this->cad(1_000), 'goods'), 2, $this->cad(1_000));
        $order->add(Sellable::of($this->mat(), 'Mat', $this->cad(3_000), 'goods'), 1, $this->cad(3_000));

        return $order;
    }

    private function dice(): SellableReference
    {
        return SellableReference::of('product', 'dice');
    }

    private function mat(): SellableReference
    {
        return SellableReference::of('product', 'mat');
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-08T12:00:00Z');
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
