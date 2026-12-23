<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Application;

use Closure;
use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Application\Contract\TransitionForcing;
use Phil\CommerceBundle\Application\OrderAmendments;
use Phil\CommerceBundle\Application\OrderChanges;
use Phil\CommerceBundle\Application\OrderFreeze;
use Phil\CommerceBundle\Application\OrderLifecycle;
use Phil\CommerceBundle\Application\OrderMarkingStore;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Application\OrderWorkflow;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Application\Quotes;
use Phil\CommerceBundle\Domain\Change\OrderChangeState;
use Phil\CommerceBundle\Domain\Exception\OrderChangeRefused;
use Phil\CommerceBundle\Domain\Exception\OrderLocked;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Quote;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\Order\QuoteState;
use Phil\CommerceBundle\Domain\ValueObject\OrderChangeLine;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceBundle\Infrastructure\Workflow\FrozenOrderGuard;
use Phil\CommerceBundle\Tests\Unit\Support\FakeGateway;
use Phil\CommerceBundle\Tests\Unit\Support\HeldOrders;
use Phil\CommerceBundle\Tests\Unit\Support\InMemoryCommerceStore;
use Phil\CommerceBundle\Tests\Unit\Support\InMemoryPayments;
use Phil\CommerceBundle\Tests\Unit\Support\InMemoryQuotes;
use Phil\CommerceBundle\Tests\Unit\Support\InMemoryReceipts;
use Phil\CommerceBundle\Tests\Unit\Support\PricedProducts;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\TransitionBlocker;

#[CoversClass(OrderFreeze::class)]
#[CoversClass(FrozenOrderGuard::class)]
#[CoversClass(OrderAmendments::class)]
#[CoversClass(OrderChanges::class)]
#[CoversClass(OrderLifecycle::class)]
#[CoversClass(Quotes::class)]
#[CoversClass(OrderLocked::class)]
#[CoversClass(OrderChangeRefused::class)]
final class OrderFreezeTest extends TestCase
{
    private const string REFUSAL = 'The order 1 is frozen: neither its lines nor its total change until it is released.';

    private DateTimeImmutable $at;

    private HeldOrders $held;

    private OrderFreeze $freeze;

    private InMemoryCommerceStore $store;

    #[Override]
    protected function setUp(): void
    {
        $this->at = new DateTimeImmutable('2026-12-23T10:00:00Z');
        $this->held = new HeldOrders('1');
        $this->freeze = new OrderFreeze([new HeldOrders('9'), $this->held]);
        $this->store = new InMemoryCommerceStore();
    }

    public function testAnOrderIsFrozenAsSoonAsOneHolderSaysSo(): void
    {
        self::assertTrue($this->freeze->isFrozen($this->orderIn(OrderState::Placed)));
        self::assertFalse($this->freeze->isFrozen($this->orderIn(OrderState::Placed, '2')));
        self::assertFalse(new OrderFreeze()->isFrozen($this->orderIn(OrderState::Placed)));
    }

    public function testAFrozenOrderIsNotAmendedUntilItIsReleased(): void
    {
        $order = $this->orderIn(OrderState::Placed);
        $amendments = new OrderAmendments(new Payments([new FakeGateway()], new InMemoryPayments()), new InMemoryReceipts(), $this->freeze);

        $this->assertRefused(static fn () => $amendments->reopen($order));
        self::assertSame(OrderState::Placed, $order->state());

        $this->held->numbers = [];
        $amendments->reopen($order);
        self::assertSame(OrderState::Cart, $order->state());
    }

    public function testNoChangeOfAFrozenOrderIsPrepared(): void
    {
        $order = $this->orderIn(OrderState::Placed);

        try {
            $this->changes()->prepare($order, $this->oneMore(), 'Phone call', 'clerk-1', $this->context(), $this->at);
            self::fail('A change of a frozen order was prepared.');
        } catch (OrderChangeRefused $orderChangeRefused) {
            self::assertSame(self::REFUSAL, $orderChangeRefused->getMessage());
        }

        self::assertSame([], $this->store->changes);
    }

    public function testAChangePreparedBeforeTheOrderWasFrozenIsNotConfirmed(): void
    {
        $order = $this->orderIn(OrderState::Placed);
        $this->held->numbers = [];
        $change = $this->changes()->prepare($order, $this->oneMore(), 'Phone call', 'clerk-1', $this->context(), $this->at);
        $this->held->numbers = ['1'];

        try {
            $this->changes()->confirm($change, $order, 'manager-1', $this->context(), $this->at);
            self::fail('A change of a frozen order was confirmed.');
        } catch (OrderChangeRefused $orderChangeRefused) {
            self::assertSame(self::REFUSAL, $orderChangeRefused->getMessage());
        }

        self::assertSame([OrderState::Placed, 1, 1_000], [$order->state(), $order->revision(), $order->total()->minorUnits]);
        self::assertSame(OrderChangeState::Prepared, $change->state());
    }

    public function testAFrozenQuoteIsNotDeclined(): void
    {
        $order = $this->orderIn(OrderState::Cart);
        $quotes = new Quotes(new OrderModifier([], [], []), new InMemoryQuotes(), $this->freeze);
        $quote = $quotes->issue($order, 'ada', $this->at, $this->at->modify('+30 days'));

        $this->assertRefused(fn (): Quote => $quotes->decline($order, $this->at));

        self::assertSame([QuoteState::Pending, OrderState::Quoted], [$quote->state(), $order->state()]);
    }

    public function testTheLifecycleDoesNotReopenAFrozenOrderEvenWithoutAGuard(): void
    {
        $order = $this->orderIn(OrderState::Placed);
        $lifecycle = $this->lifecycle();

        $this->assertRefused(fn () => $lifecycle->reopen($order, $this->at));

        self::assertSame(OrderState::Placed, $order->state());
        self::assertSame([], $this->store->moves);
    }

    public function testAFrozenOrderIsStillCancelled(): void
    {
        $order = $this->orderIn(OrderState::Placed);

        $this->lifecycle()->cancel($order, $this->at);

        self::assertSame(OrderState::Cancelled, $order->state());
    }

    #[TestWith([OrderState::Cart])]
    #[TestWith([OrderState::Quoted])]
    public function testAFrozenOrderIsNotForcedBackToWhereItChanges(OrderState $to): void
    {
        $order = $this->orderIn(OrderState::Placed);
        $lifecycle = $this->lifecycle();

        $this->assertRefused(fn () => $lifecycle->force($order, $to, 'manager-1', 'Mistake', $this->at));
        self::assertSame(OrderState::Placed, $order->state());
        self::assertSame([], $this->store->moves);

        $this->held->numbers = [];
        $lifecycle->force($order, $to, 'manager-1', 'Mistake', $this->at);
        self::assertSame($to, $order->state());
    }

    public function testAFrozenOrderCancelledByMistakeIsForcedBackToPlaced(): void
    {
        $order = $this->orderIn(OrderState::Placed);
        $lifecycle = $this->lifecycle();

        $lifecycle->force($order, OrderState::Cancelled, 'manager-1', 'Fraud', $this->at);
        $lifecycle->force($order, OrderState::Placed, 'manager-1', 'Mistake', $this->at);

        self::assertSame(OrderState::Placed, $order->state());
    }

    public function testTheWorkflowItselfClosesReopenToAFrozenOrder(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(FrozenOrderGuard::EVENT, new FrozenOrderGuard($this->freeze));

        $workflow = OrderWorkflow::create(new OrderMarkingStore(), $dispatcher);
        $order = $this->orderIn(OrderState::Placed);

        self::assertFalse($workflow->can($order, OrderWorkflow::REOPEN));
        self::assertTrue($workflow->can($order, OrderWorkflow::CANCEL));
        self::assertTrue($workflow->can($this->orderIn(OrderState::Placed, '2'), OrderWorkflow::REOPEN));

        $blockers = iterator_to_array($workflow->buildTransitionBlockerList($order, OrderWorkflow::REOPEN), false);
        self::assertSame(['The order is frozen.'], array_map(static fn (TransitionBlocker $blocker): string => $blocker->getMessage(), $blockers));
    }

    public function testTheGuardLeavesOtherSubjectsAlone(): void
    {
        $event = new GuardEvent(new stdClass(), new Marking(), new Transition('reopen', 'placed', 'cart'));

        new FrozenOrderGuard($this->freeze)($event);

        self::assertFalse($event->isBlocked());
    }

    /**
     * @param Closure(): mixed $change
     */
    private function assertRefused(Closure $change): void
    {
        try {
            $change();
        } catch (OrderLocked $orderLocked) {
            self::assertSame(self::REFUSAL, $orderLocked->getMessage());

            return;
        }

        self::fail('A frozen order changed.');
    }

    private function lifecycle(): OrderLifecycle
    {
        $anyone = new class implements TransitionForcing {
            #[Override]
            public function allows(Order $order, OrderState $to, string $actor): bool
            {
                return true;
            }
        };

        return new OrderLifecycle(OrderWorkflow::create(new OrderMarkingStore()), $anyone, $this->store, freeze: $this->freeze);
    }

    private function changes(): OrderChanges
    {
        return new OrderChanges($this->store, new OrderModifier([new PricedProducts()], [], []), new InMemoryReceipts(), freeze: $this->freeze);
    }

    /**
     * @return list<OrderChangeLine>
     */
    private function oneMore(): array
    {
        return [OrderChangeLine::of(SellableReference::of('product', 'dice'), 2)];
    }

    private function context(): PricingContext
    {
        return PricingContext::of(1, $this->at);
    }

    private function orderIn(OrderState $state, string $number = '1'): Order
    {
        $price = Money::of(1_000, Currency::of('CAD'));
        $order = Order::open($number, Currency::of('CAD'));
        $order->add(Sellable::of(SellableReference::of('product', 'dice'), 'Dice', $price, 'goods'), 1, $price);

        if (OrderState::Placed === $state) {
            $order->place($this->at);
        }

        return $order;
    }
}
