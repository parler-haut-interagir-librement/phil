<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Unit\Application;

use DateInterval;
use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Application\Contract\SellableStock;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Application\PaymentMethods;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Application\Port\OrderProcessor;
use Phil\CommerceBundle\Domain\Adjustment\AdjustmentType;
use Phil\CommerceBundle\Domain\Exception\OrderLocked;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Order\CartIssueKind;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\ValueObject\Adjustment;
use Phil\CommerceBundle\Domain\ValueObject\CartIssue;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceStorefrontBundle\Application\ActiveCart;
use Phil\CommerceStorefrontBundle\Application\CheckoutFlow;
use Phil\CommerceStorefrontBundle\Application\Contract\CustomerAccounts;
use Phil\CommerceStorefrontBundle\Application\Contract\DeliveryOptionSource;
use Phil\CommerceStorefrontBundle\Application\Contract\OrderStock;
use Phil\CommerceStorefrontBundle\Application\Contract\TaxZones;
use Phil\CommerceStorefrontBundle\Application\NoDeliveryOptions;
use Phil\CommerceStorefrontBundle\Application\Placement;
use Phil\CommerceStorefrontBundle\Domain\Exception\ReviewOutdated;
use Phil\CommerceStorefrontBundle\Domain\Exception\StorefrontRefused;
use Phil\CommerceStorefrontBundle\Domain\Model\Cart;
use Phil\CommerceStorefrontBundle\Domain\Model\Checkout;
use Phil\CommerceStorefrontBundle\Domain\Repository\CheckoutRepository;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\DeliveryOption;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\EmailAddress;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\ShippingAddress;
use Phil\CommerceStorefrontBundle\Tests\Unit\Fixture\InMemoryCommerce;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * Checkout on the core's own services and stores in memory: the details and their tax zone, the delivery, the methods
 * the core accepts now, the issues the review keeps on the cart, the placement once per key, and a payment that fails
 * to start without undoing the placement.
 */
#[CoversClass(CheckoutFlow::class)]
#[CoversClass(ReviewOutdated::class)]
#[CoversClass(Placement::class)]
final class CheckoutFlowTest extends TestCase
{
    private const string KEY = 'a-key-of-sixteen-or-more';

    private InMemoryCommerce $commerce;

    /** @var array<string, Checkout> */
    private array $checkouts = [];

    private int $checkoutsAdded = 0;

    /** @var list<DeliveryOption> */
    private array $options = [];

    private bool $registers = false;

    /** @var list<string> */
    private array $registered = [];

    #[Override]
    protected function setUp(): void
    {
        $this->commerce = new InMemoryCommerce();
    }

    public function testTheDetailsAreKeptBesideTheOrderAndTaxItWhereItGoes(): void
    {
        $active = $this->active();
        $flow = $this->flow();

        $checkout = $flow->describe($active, EmailAddress::of('buyer@example.com'), $this->address('CA'), true);

        self::assertSame($checkout, $flow->checkoutOf($active));
        self::assertSame('buyer@example.com', $checkout->email()?->value);
        self::assertFalse($checkout->wantsAccount(), 'No account is asked for where the store makes none.');
        self::assertSame('QC', $active->order->taxZone());
        self::assertEquals($this->commerce->now, $active->cart->checkoutStartedAt());
        self::assertSame(1, $this->commerce->commits);

        $this->registers = true;
        $again = $this->flow()->describe($active, EmailAddress::of('other@example.com'), $this->address('US'), true);
        self::assertSame($checkout, $again, 'A second description changes the same checkout.');
        self::assertSame(1, $this->checkoutsAdded);
        self::assertTrue($again->wantsAccount());
        self::assertSame('QC', $active->order->taxZone(), 'An address of no known zone leaves the zone as it was.');
    }

    public function testNoCheckoutStartsFromAnEmptyCartOrAPlacedOrder(): void
    {
        $empty = new ActiveCart($this->cartFor('SHOP-2'), Order::open('SHOP-2', InMemoryCommerce::cad(0)->currency));

        foreach ([$empty, $this->placedCart()] as $active) {
            try {
                $this->flow()->describe($active, EmailAddress::of('buyer@example.com'), $this->address('CA'), false);
                self::fail('The checkout should have been refused.');
            } catch (StorefrontRefused) {
                self::assertNull($this->flow()->checkoutOf($active));
            }
        }
    }

    public function testTheDeliveryIsOneOfTheOptionsOffered(): void
    {
        $this->options = [DeliveryOption::of('post', 'Post', InMemoryCommerce::cad(900))];
        $active = $this->active();
        $flow = $this->flow();
        self::assertSame($this->options, $flow->deliveryOptions($active));

        try {
            $flow->chooseDelivery($active, 'drone');
            self::fail('A method not offered should be refused.');
        } catch (StorefrontRefused) {
            self::assertNull($active->order->deliveryMethod());
        }

        $this->commerce->now = new DateTimeImmutable('2026-12-08 21:00:00 UTC');
        $flow->chooseDelivery($active, 'post');
        self::assertSame('post', $active->order->deliveryMethod());
        self::assertEquals($this->commerce->now, $active->cart->touchedAt());
        self::assertSame(1, $this->commerce->commits);

        $this->expectException(StorefrontRefused::class);
        $flow->chooseDelivery($this->placedCart(), 'post');
    }

    public function testThePaymentMethodsAreTheConfiguredOnesTheCoreAcceptsNow(): void
    {
        self::assertSame(['redirect', 'gone', 'offline'], $this->flow(['redirect', 'gone', 'offline'])->paymentMethods());
        self::assertSame(['redirect', 'offline'], $this->flow(['redirect', 'gone', 'offline'], new PaymentMethods([$this->commerce->gateway]))->paymentMethods());
        self::assertSame(['cash'], $this->flow(['gone', 'cash'], new PaymentMethods([], ['cash']))->paymentMethods());
    }

    public function testTheBuyerAcceptsTheNewPrices(): void
    {
        $active = $this->active();
        $dice = SellableReference::of('product', 'dice');
        $active->order->raise(CartIssue::priceChanged($dice, InMemoryCommerce::cad(1000), InMemoryCommerce::cad(1200)));
        $active->order->raise(CartIssue::unavailable(SellableReference::of('product', 'mat')));

        $this->commerce->now = new DateTimeImmutable('2026-12-08 21:00:00 UTC');

        $this->flow()->acknowledgePriceChanges($active);

        self::assertSame([CartIssueKind::Unavailable], array_map(static fn (CartIssue $issue): CartIssueKind => $issue->kind, $active->order->issues()));
        self::assertEquals($this->commerce->now, $active->cart->touchedAt());
        self::assertSame(1, $this->commerce->commits);

        $this->expectException(StorefrontRefused::class);
        $this->flow()->acknowledgePriceChanges($this->placedCart());
    }

    public function testTheOrderIsPlacedAndItsPaymentStartedOncePerKey(): void
    {
        $this->registers = true;
        $active = $this->described(wantsAccount: true);
        $flow = $this->flow();
        $this->commerce->now = new DateTimeImmutable('2026-12-08 21:00:00 UTC');

        $placement = $flow->place($active, self::KEY, 'redirect', $this->reviewed($active));

        self::assertSame('SHOP-1', $placement->orderNumber);
        self::assertSame('https://pay.example/', substr((string) $placement->payment?->redirectUrl, 0, 20));
        self::assertFalse($placement->repeated);
        self::assertSame(OrderState::Placed, $active->order->state());
        self::assertSame('customer-1', $active->order->customer(), "The account asked for is the order's customer.");
        self::assertSame(['buyer@example.com'], $this->registered);
        self::assertSame('redirect', $active->order->paymentMethod());
        self::assertEquals($this->commerce->now, $active->cart->touchedAt());
        self::assertTrue($flow->checkoutOf($active)?->isPlacedUnder(self::KEY));
        self::assertSame(3, $this->commerce->commits, 'The details, the placement, then the payment.');
        self::assertCount(1, $this->commerce->payments->forOrder('SHOP-1'));

        $repeat = $flow->place($active, self::KEY, 'redirect', $this->reviewed($active));
        self::assertTrue($repeat->repeated);
        self::assertNull($repeat->payment);
        self::assertCount(1, $this->commerce->payments->forOrder('SHOP-1'), 'The same key starts no second payment.');

        $this->expectException(StorefrontRefused::class);
        $flow->place($active, 'another-key-of-sixteen', 'redirect', $this->reviewed($active));
    }

    public function testARepeatStartsThePaymentTheFirstSubmissionStoppedBefore(): void
    {
        $active = $this->interrupted();
        $commits = $this->commerce->commits;

        // Until then, the first submission may still be waiting for the processor.
        $this->later(89);
        self::assertEquals(new Placement('SHOP-1', null, true), $this->flow()->place($active, self::KEY, 'redirect', $this->reviewed($active)));
        self::assertSame([], $this->commerce->payments->forOrder('SHOP-1'));

        $this->later(1);
        $repeat = $this->flow()->place($active, self::KEY, 'inline', $this->reviewed($active));
        self::assertTrue($repeat->repeated);
        self::assertStringStartsWith('https://pay.example/', (string) $repeat->payment?->redirectUrl, 'The method is the one the order was placed with.');
        self::assertCount(1, $this->commerce->payments->forOrder('SHOP-1'));
        self::assertSame($commits + 1, $this->commerce->commits);

        $this->later(90);
        self::assertNull($this->flow()->place($active, self::KEY, 'redirect', $this->reviewed($active))->payment);
        self::assertCount(1, $this->commerce->payments->forOrder('SHOP-1'), 'A payment started is never started again.');
    }

    public function testARepeatStartsNoPaymentThatCannotOrNeedNotStart(): void
    {
        foreach (['refused' => 'SHOP-1', 'down' => 'SHOP-2'] as $method => $number) {
            $active = $this->interrupted($number, $method);
            $this->later(90);
            self::assertEquals(new Placement($number, null, true), $this->flow()->place($active, self::KEY, $method, $this->reviewed($active)));
        }

        $withdrawn = $this->interrupted('SHOP-3');
        $this->later(90);
        self::assertNull($this->flow(['offline'])->place($withdrawn, self::KEY, 'redirect', $this->reviewed($withdrawn))->payment);
        self::assertSame([], $this->commerce->payments->forOrder('SHOP-3'));

        $failed = $this->interrupted('SHOP-4');
        $payment = Payment::create($failed->order, 'redirect', InMemoryCommerce::cad(1200), $this->commerce->now);
        $payment->abandon();

        $this->commerce->payments->add($payment);
        $this->later(90);
        self::assertNull($this->flow()->place($failed, self::KEY, 'redirect', $this->reviewed($failed))->payment, 'The confirmation offers to pay again after a failure.');

        $cancelled = $this->interrupted('SHOP-5');
        $cancelled->order->cancel($this->commerce->now);
        $this->later(90);
        $commits = $this->commerce->commits;
        self::assertNull($this->flow()->place($cancelled, self::KEY, 'redirect', $this->reviewed($cancelled))->payment);
        self::assertSame($commits, $this->commerce->commits);

        $free = $this->interrupted('SHOP-6', price: 0);
        $this->later(90);
        self::assertNull($this->flow()->place($free, self::KEY, 'redirect', $this->reviewed($free))->payment);
        self::assertSame([], $this->commerce->payments->forOrder('SHOP-6'));

        $this->expectException(StorefrontRefused::class);
        $this->flow()->place($withdrawn, 'another-key-of-sixteen', 'redirect', $this->reviewed($withdrawn));
    }

    public function testASignedInBuyerOrdersAsTheirCustomerWithoutANewAccount(): void
    {
        $this->registers = true;
        $active = $this->described(wantsAccount: true);

        $this->flow()->place($active, self::KEY, 'offline', $this->reviewed($active), 'ada');

        self::assertSame('ada', $active->order->customer());
        self::assertSame([], $this->registered);
    }

    public function testAPlacementNeedsAValidKeyTheDetailsAnOfferedMethodAndTheDelivery(): void
    {
        $this->assertNotPlaced($this->described(), 'short', 'redirect');
        $this->assertNotPlaced($this->active('SHOP-3'), self::KEY, 'redirect');
        $this->assertNotPlaced($this->described(), self::KEY, 'cheque');
        $this->options = [DeliveryOption::of('post', 'Post', InMemoryCommerce::cad(900))];
        $this->assertNotPlaced($this->described(), self::KEY, 'redirect');
    }

    public function testTheIssuesTheReviewFindsAreCommittedAndNothingIsPlaced(): void
    {
        $active = $this->described();
        $commits = $this->commerce->commits;
        $withdrawn = new OrderModifier([$this->commerce], [], [], paymentMethods: new PaymentMethods([], ['cash']));

        try {
            $this->flow(modifier: $withdrawn)->place($active, self::KEY, 'redirect', $this->reviewed($active));
            self::fail('A cart with an issue should not be placed.');
        } catch (OrderLocked) {
            self::assertSame(OrderState::Cart, $active->order->state());
            self::assertSame(CartIssueKind::PaymentMethodWithdrawn, $active->order->issues()[0]->kind ?? null);
            self::assertSame($commits + 1, $this->commerce->commits, 'The issues are committed for the review to show.');
            self::assertFalse($this->flow()->checkoutOf($active)?->isPlacedUnder(self::KEY));
            self::assertSame([], $this->commerce->payments->forOrder('SHOP-1'));
        }
    }

    public function testTheStockIsLockedBeforeThePlacementAndReservedAfterIt(): void
    {
        $stock = new class implements OrderStock {
            /** @var list<array{string, OrderState, DateTimeImmutable|null}> */
            public array $calls = [];

            #[Override]
            public function lock(Order $order): void
            {
                $this->calls[] = ['lock', $order->state(), null];
            }

            #[Override]
            public function reserve(Order $order, DateTimeImmutable $at): void
            {
                $this->calls[] = ['reserve', $order->state(), $at];
            }
        };
        $active = $this->described();
        $this->flow(stock: $stock)->place($active, self::KEY, 'offline', $this->reviewed($active));

        self::assertEquals([['lock', OrderState::Cart, null], ['reserve', OrderState::Placed, $this->commerce->now()]], $stock->calls);
    }

    public function testADeliveryIsNeededWhileTheOneChosenIsNotOffered(): void
    {
        $post = DeliveryOption::of('post', 'Post', InMemoryCommerce::cad(900));
        $pickup = DeliveryOption::of('pickup', 'Pickup', InMemoryCommerce::cad(0));
        $active = $this->described();
        self::assertFalse($this->flow()->needsDelivery($active), 'Nothing to choose from, and nothing chosen.');

        $this->options = [$pickup, $post];
        self::assertTrue($this->flow()->needsDelivery($active));
        $this->flow()->chooseDelivery($active, 'post');
        self::assertFalse($this->flow()->needsDelivery($active));

        foreach ([[$pickup], []] as $left) {
            $this->options = $left;
            self::assertTrue($this->flow()->needsDelivery($active));
            $this->assertNotPlaced($active, self::KEY, 'redirect');
        }

        $this->options = [$post];
        $active->order->raise(CartIssue::unavailable(SellableReference::of('product', 'mat')));
        self::assertFalse($this->flow()->needsDelivery($active), 'Another issue is for the review to show.');
        $active->order->raise(CartIssue::deliveryMethodWithdrawn('post'));
        self::assertTrue($this->flow()->needsDelivery($active), 'The core found the method withdrawn.');

        self::assertFalse($this->flow()->needsDelivery($this->placedCart()), 'An order placed has nothing left to choose.');
    }

    public function testAnApplicationThatOffersNoOptionHandlesTheDeliveryItself(): void
    {
        $active = $this->described();
        $active->order->chooseDeliveryMethod('its-own');

        self::assertFalse($this->flow(delivery: new NoDeliveryOptions())->needsDelivery($active));
        $this->flow(delivery: new NoDeliveryOptions())->place($active, self::KEY, 'offline', $this->reviewed($active));

        self::assertSame(OrderState::Placed, $active->order->state());
    }

    public function testAnOrderThatIsNotTheOneReviewedIsNotPlaced(): void
    {
        $this->registers = true;
        self::assertNull($this->flow()->fingerprint($this->active('SHOP-2')), 'There is nothing to review before the details.');
        $active = $this->described(wantsAccount: true);
        $reviewed = $this->reviewed($active);
        $commits = $this->commerce->commits;
        // The cart is the same, and its total is not: a charge began since the page was shown.
        $charged = new OrderModifier([$this->commerce], [], [new class implements OrderProcessor {
            #[Override]
            public function process(Order $order): void
            {
                $order->replaceAdjustments(AdjustmentType::Fee, [Adjustment::of(AdjustmentType::Fee, 'Handling', InMemoryCommerce::cad(300))]);
            }
        }]);

        foreach ([$reviewed, ''] as $given) {
            try {
                $this->flow(modifier: $charged)->place($active, self::KEY, 'redirect', $given);
                self::fail('The order was placed at a total the buyer did not see.');
            } catch (ReviewOutdated) {
                self::assertSame(OrderState::Cart, $active->order->state());
                self::assertSame([], $this->registered, 'No account is made for an order that is not placed.');
                self::assertSame([], $this->commerce->payments->forOrder('SHOP-1'));
            }
        }

        self::assertSame($commits + 2, $this->commerce->commits, 'The recomputed order is committed for the review to show.');
        $this->flow(modifier: $charged)->place($active, self::KEY, 'redirect', $this->reviewed($active));
        self::assertSame(OrderState::Placed, $active->order->state());
        self::assertSame(1500, $active->order->total()->minorUnits);
    }

    /**
     * A sale reserved to named customers is refused to an order that names nobody.
     */
    public function testTheReviewKnowsTheCustomer(): void
    {
        $active = $this->described();
        $sellables = self::createStub(SellableStock::class);
        $sellables->method('covers')->willReturnCallback(static fn (SellableReference $reference, int $quantity, Order $order): bool => 'ada' === $order->customer());
        $reserved = new OrderModifier([$this->commerce], [], [], stocks: [$sellables]);

        $this->flow(modifier: $reserved)->place($active, self::KEY, 'redirect', $this->reviewed($active), 'ada');

        self::assertSame(OrderState::Placed, $active->order->state());
    }

    /**
     * The customer the order takes at its placement, signed in or registered then, may change what the processors find.
     */
    #[TestWith(['ada'])]
    #[TestWith([null])]
    public function testAnIssueFoundOnceTheOrderHasItsCustomerIsCommittedToo(?string $customer): void
    {
        $this->registers = true;
        $active = $this->described(wantsAccount: null === $customer);
        $commits = $this->commerce->commits;
        $withdrawn = new OrderModifier([$this->commerce], [], [new class implements OrderProcessor {
            #[Override]
            public function process(Order $order): void
            {
                if (null !== $order->customer()) {
                    $order->raise(CartIssue::deliveryMethodWithdrawn('post'));
                }
            }
        }]);

        try {
            $this->flow(modifier: $withdrawn)->place($active, self::KEY, 'redirect', $this->reviewed($active), $customer);
            self::fail('A cart with an issue should not be placed.');
        } catch (OrderLocked) {
            self::assertSame(OrderState::Cart, $active->order->state());
            self::assertSame($commits + 1, $this->commerce->commits);
        }
    }

    public function testAPaymentThatFailsToStartLeavesTheOrderPlacedToPayAgain(): void
    {
        foreach (['refused' => 'SHOP-1', 'down' => 'SHOP-2'] as $method => $number) {
            $active = $this->described($number);
            $commits = $this->commerce->commits;

            $placement = $this->flow()->place($active, self::KEY, $method, $this->reviewed($active));

            self::assertSame($number, $placement->orderNumber);
            self::assertNull($placement->payment);
            self::assertFalse($placement->repeated);
            self::assertSame(OrderState::Placed, $active->order->state());
            self::assertSame($commits + 1, $this->commerce->commits, 'The placement is committed, no payment after it.');
        }
    }

    private function assertNotPlaced(ActiveCart $active, string $key, string $method): void
    {
        try {
            $this->flow()->place($active, $key, $method, $this->reviewed($active));
            self::fail('The placement should have been refused.');
        } catch (StorefrontRefused) {
            self::assertSame(OrderState::Cart, $active->order->state());
            self::assertNull($active->order->paymentMethod());
        }
    }

    /**
     * @param list<string> $methods
     */
    private function flow(array $methods = ['redirect', 'inline', 'offline', 'refused', 'down'], ?PaymentMethods $accepted = null, ?OrderModifier $modifier = null, ?DeliveryOptionSource $delivery = null, ?OrderStock $stock = null): CheckoutFlow
    {
        $test = $this;

        return new CheckoutFlow(
            new readonly class($test) implements CheckoutRepository {
                public function __construct(private CheckoutFlowTest $test)
                {
                }

                #[Override]
                public function find(string $orderNumber): ?Checkout
                {
                    return $this->test->storedCheckout($orderNumber);
                }

                #[Override]
                public function add(Checkout $checkout): void
                {
                    $this->test->storeCheckout($checkout);
                }

                #[Override]
                public function placedBefore(DateTimeImmutable $before, int $limit): array
                {
                    return [];
                }
            },
            $modifier ?? new OrderModifier([$this->commerce], [], []),
            new Payments([$this->commerce->gateway], $this->commerce->payments),
            $delivery ?? new readonly class($this->options) implements DeliveryOptionSource {
                /**
                 * @param list<DeliveryOption> $options
                 */
                public function __construct(private array $options)
                {
                }

                #[Override]
                public function for(Order $order): array
                {
                    return $this->options;
                }
            },
            new class implements TaxZones {
                #[Override]
                public function zoneOf(ShippingAddress $address): ?string
                {
                    return 'CA' === $address->country ? 'QC' : null;
                }
            },
            new readonly class($test, $this->registers) implements CustomerAccounts {
                public function __construct(private CheckoutFlowTest $test, private bool $registers)
                {
                }

                #[Override]
                public function customerOf(string $userIdentifier): ?string
                {
                    return null;
                }

                #[Override]
                public function registers(): bool
                {
                    return $this->registers;
                }

                #[Override]
                public function register(EmailAddress $email, ShippingAddress $address): string
                {
                    return $this->test->register($email);
                }
            },
            $this->commerce,
            $this->commerce,
            $methods,
            $accepted,
            $stock,
        );
    }

    public function storedCheckout(string $orderNumber): ?Checkout
    {
        return $this->checkouts[$orderNumber] ?? null;
    }

    public function storeCheckout(Checkout $checkout): void
    {
        $this->checkouts[$checkout->orderNumber] = $checkout;
        ++$this->checkoutsAdded;
    }

    public function register(EmailAddress $email): string
    {
        $this->registered[] = $email->value;

        return 'customer-'.\count($this->registered);
    }

    private function reviewed(ActiveCart $active): string
    {
        return (string) $this->flow()->fingerprint($active);
    }

    private function active(string $number = 'SHOP-1'): ActiveCart
    {
        return new ActiveCart($this->cartFor($number), $this->commerce->cart($number));
    }

    private function described(string $number = 'SHOP-1', bool $wantsAccount = false): ActiveCart
    {
        $active = $this->active($number);
        $this->flow()->describe($active, EmailAddress::of('buyer@example.com'), $this->address('CA'), $wantsAccount);

        return $active;
    }

    /**
     * An order placed whose first submission stopped before it started the payment.
     */
    private function interrupted(string $number = 'SHOP-1', string $method = 'redirect', int $price = 1200): ActiveCart
    {
        $active = $this->described($number);

        if (0 === $price) {
            $order = Order::open($number, InMemoryCommerce::cad(0)->currency);
            $order->add(Sellable::of(SellableReference::of('product', 'dice'), 'Dice', InMemoryCommerce::cad(0), 'goods'), 1, InMemoryCommerce::cad(0));
            $active = new ActiveCart($active->cart, $order);
        }

        $active->order->place($this->commerce->now);
        $this->storedCheckout($number)?->place(self::KEY, $method, $this->commerce->now);

        return $active;
    }

    private function later(int $seconds): void
    {
        $this->commerce->now = $this->commerce->now->add(new DateInterval('PT'.$seconds.'S'));
    }

    private function placedCart(): ActiveCart
    {
        return new ActiveCart($this->cartFor('SHOP-9'), $this->commerce->placed('SHOP-9'));
    }

    private function cartFor(string $number): Cart
    {
        return Cart::open(hash('sha256', $number), $number, 'web', new DateTimeImmutable('2026-12-08 19:00:00 UTC'));
    }

    private function address(string $country): ShippingAddress
    {
        return ShippingAddress::of('Ada Lovelace', '1 Main Street', '', 'Montreal', 'QC', 'H2X 1Y4', $country);
    }
}
