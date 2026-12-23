<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Functional;

use Closure;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Phil\CommerceBundle\Application\OrderAmendments;
use Phil\CommerceBundle\Application\OrderChanges;
use Phil\CommerceBundle\Application\OrderFreeze;
use Phil\CommerceBundle\Application\OrderLifecycle;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Application\OrderWorkflow;
use Phil\CommerceBundle\Application\Quotes;
use Phil\CommerceBundle\Domain\Exception\OrderChangeRefused;
use Phil\CommerceBundle\Domain\Exception\OrderLocked;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceBundle\Infrastructure\Workflow\FrozenOrderGuard;
use Phil\CommerceBundle\PhilCommerceBundle;
use Phil\CommerceBundle\Tests\Functional\App\PaidInInstalments;
use Phil\Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * A holder plugged in by autoconfiguration freezes an order for every service of the container that would make it a
 * cart again.
 */
#[CoversClass(PhilCommerceBundle::class)]
#[CoversClass(OrderFreeze::class)]
#[CoversClass(FrozenOrderGuard::class)]
final class FrozenOrderTest extends FunctionalTestCase
{
    private DateTimeImmutable $at;

    protected function setUp(): void
    {
        parent::setUp();
        $this->at = new DateTimeImmutable('2026-12-23T10:00:00Z');
        $this->createSchema($this->service('doctrine.orm.entity_manager', EntityManagerInterface::class));
        $this->service(PaidInInstalments::class, PaidInInstalments::class)->active = ['F-1' => true, 'F-2' => true];
    }

    public function testEveryWayBackToACartIsClosedToAFrozenOrder(): void
    {
        $order = $this->placed('F-1');
        $context = PricingContext::of(1, $this->at);
        $lifecycle = $this->service(OrderLifecycle::class, OrderLifecycle::class);

        self::assertFalse($lifecycle->can($order, OrderWorkflow::REOPEN));
        self::assertFalse($this->service(OrderWorkflow::SERVICE, WorkflowInterface::class)->can($order, OrderWorkflow::REOPEN));

        $this->assertRefused(OrderLocked::class, fn () => $lifecycle->reopen($order, $this->at));
        $this->assertRefused(OrderLocked::class, fn () => $this->service(OrderAmendments::class, OrderAmendments::class)->reopen($order));
        $this->assertRefused(OrderChangeRefused::class, fn () => $this->service(OrderChanges::class, OrderChanges::class)->prepare($order, [], 'Phone call', 'clerk-1', $context, $this->at));

        self::assertSame(OrderState::Placed, $order->state());
    }

    public function testAFrozenQuoteIsNotDeclined(): void
    {
        $order = $this->cart('F-2');
        $quotes = $this->service(Quotes::class, Quotes::class);
        $quotes->issue($order, 'ada', $this->at, $this->at->modify('+30 days'));
        $this->service('doctrine.orm.entity_manager', EntityManagerInterface::class)->flush();

        $this->assertRefused(OrderLocked::class, fn () => $quotes->decline($order, $this->at));

        self::assertSame(OrderState::Quoted, $order->state());
    }

    public function testAnOrderNobodyHoldsIsReopened(): void
    {
        $order = $this->placed('F-3');

        $this->service(OrderAmendments::class, OrderAmendments::class)->reopen($order);

        self::assertSame(OrderState::Cart, $order->state());
    }

    /**
     * @param class-string<OrderLocked|OrderChangeRefused> $refusal
     * @param Closure(): mixed                             $change
     */
    private function assertRefused(string $refusal, Closure $change): void
    {
        try {
            $change();
        } catch (OrderLocked|OrderChangeRefused $refused) {
            self::assertInstanceOf($refusal, $refused);
            self::assertStringContainsString('is frozen', $refused->getMessage());

            return;
        }

        self::fail('A frozen order changed.');
    }

    private function placed(string $number): Order
    {
        $order = $this->cart($number);
        $this->service(OrderModifier::class, OrderModifier::class)->place($order, $this->at);

        return $order;
    }

    private function cart(string $number): Order
    {
        $order = Order::open($number, Currency::of('CAD'));
        $this->service(OrderModifier::class, OrderModifier::class)->add($order, SellableReference::of('product', 'dice'), 1, PricingContext::of(1, $this->at));

        return $order;
    }
}
