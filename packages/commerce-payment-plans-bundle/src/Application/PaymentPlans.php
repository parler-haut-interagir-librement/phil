<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Application;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Application\Contract\FrozenOrders;
use Phil\CommerceBundle\Application\DeferredSales;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Domain\Deferred\BalanceTrigger;
use Phil\CommerceBundle\Domain\Deferred\Fulfilment;
use Phil\CommerceBundle\Domain\Deferred\StockCommitment;
use Phil\CommerceBundle\Domain\Exception\DeferredSaleRefused;
use Phil\CommerceBundle\Domain\Model\DeferredSale;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Repository\PaymentRepository;
use Phil\CommerceBundle\Domain\ValueObject\DeferredSalePolicy;
use Phil\CommerceBundle\Domain\ValueObject\Deposit;
use Phil\CommercePaymentPlansBundle\Domain\Contract\PaymentPlanRepository;
use Phil\CommercePaymentPlansBundle\Domain\Event\PaymentPlanEvent;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanChanged;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanRefused;
use Phil\CommercePaymentPlansBundle\Domain\Instalment;
use Phil\CommercePaymentPlansBundle\Domain\PaymentPlan;
use Phil\CommercePaymentPlansBundle\Domain\PlanTerms;
use Phil\Money\Money;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Orders paid in instalments through the deferred sales of phil/commerce-bundle. Each plan opens a deferred sale whose
 * deposit is the first instalment, whose stock is put aside from the order and whose goods leave only once it is
 * settled: `DeferredSales::mayFulfil()` stays false until the last instalment is paid, for every module that ships.
 *
 * Charging is the application's: a scheduled task charges `amountToCharge()` of each plan `due()` from the buyer's
 * stored payment method; once the processor says how it went, the order goes to `recordPayments()`, or to
 * `recordDecline()` when the charge failed. The task calls `lapse()` to default the plans past their correction period.
 *
 * Each call that changes a plan runs in a transaction of the application that also flushes the unit of work, where its
 * deferred sale waits: `EntityManagerInterface::wrapInTransaction()`.
 */
final readonly class PaymentPlans implements FrozenOrders
{
    /** The most plans one call to `due()` or `lapse()` gives. */
    public const int MAX_BATCH = 500;

    public function __construct(
        private PaymentPlanRepository $plans,
        private ConfiguredTerms $terms,
        private DeferredSales $sales,
        private Payments $payments,
        private PaymentRepository $orderPayments,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * @return list<PlanTerms> the terms offered for the order at `$at`: its total, taxes and shipping included, at least
     *                         their minimum, with two instalments or more before their deadline
     */
    public function offers(Order $order, DateTimeImmutable $at): array
    {
        return $this->terms->offeredFor($order->total(), $at);
    }

    /**
     * The schedule the buyer accepts before paying the first instalment.
     *
     * @return non-empty-list<Instalment>
     *
     * @throws PaymentPlanRefused when the terms are unknown or do not offer a plan for the order
     */
    public function preview(Order $order, string $terms, DateTimeImmutable $at): array
    {
        return $this->terms->get($terms)->schedule($order->total(), $at);
    }

    /**
     * Pays a placed order in instalments under the named terms, then reads what its payments already hold.
     *
     * @param list<Money>|null $accepted the amounts of the schedule the buyer accepted: as a deadline nears, `preview()` a
     *                                   moment earlier may have shown more instalments; `null` opens without comparing
     *
     * @throws PaymentPlanRefused  when the order already has a plan, the terms are unknown or do not offer one, or the
     *                             schedule is no longer the one accepted
     * @throws DeferredSaleRefused when the order is not placed, or is already deferred otherwise
     */
    public function open(Order $order, string $terms, DateTimeImmutable $at, ?array $accepted = null): PaymentPlan
    {
        if ($this->plans->find($order->number) instanceof PaymentPlan) {
            throw PaymentPlanRefused::alreadyOpen($order->number);
        }

        [$plan, $events] = PaymentPlan::open($order->number, $order->total(), $this->terms->get($terms), $at);

        if (null !== $accepted && !$this->isSplitInto($plan, $accepted)) {
            throw PaymentPlanRefused::scheduleChanged($order->number);
        }

        $policy = new DeferredSalePolicy(Deposit::fixed($plan->instalments[0]->amount), BalanceTrigger::Manual, StockCommitment::OnOrder, Fulfilment::OnBalance);
        $this->sales->open($order, $policy, $at);
        array_push($events, ...$this->follow($plan, $order, $at));
        $this->plans->add($plan);
        $this->publish($events);

        return $plan;
    }

    /**
     * Reads the order's payments again — after a charge, a refund — and moves its plan and its deferred sale on. An
     * order without a plan gives `null`.
     */
    public function recordPayments(Order $order, DateTimeImmutable $at): ?PaymentPlan
    {
        $plan = $this->plans->find($order->number);

        if ($plan instanceof PaymentPlan) {
            $events = $this->follow($plan, $order, $at);
            $this->plans->update($plan);
            $this->publish($events);
        }

        return $plan;
    }

    /**
     * The charge of the order's due instalment was declined: `InstalmentDeclined` tells the buyer until when they may
     * fix it.
     *
     * @throws PaymentPlanRefused when the order has no plan, or nothing of it is due
     */
    public function recordDecline(string $orderNumber, DateTimeImmutable $at): PaymentPlan
    {
        $plan = $this->get($orderNumber);
        $this->publish($plan->recordDecline($at));

        return $plan;
    }

    /**
     * @return list<PaymentPlan> up to `$limit` plans with an instalment due at `$at`, the longest due first
     */
    public function due(DateTimeImmutable $at, int $limit = self::MAX_BATCH): array
    {
        return $this->plans->due($at, max(1, min($limit, self::MAX_BATCH)));
    }

    /**
     * What to charge the buyer now: `amountDue()` less the payments the processor has not settled yet, so that a charge
     * under way is not taken twice; zero when there is nothing to charge.
     *
     * @throws PaymentPlanRefused when the order has no plan
     */
    public function amountToCharge(Order $order, DateTimeImmutable $at): Money
    {
        $amount = $this->amountDue($order->number, $at);

        foreach ($this->underWay($order->number) as $payment) {
            $amount = $amount->subtract($payment->amount);
        }

        return $amount->isPositive() ? $amount : Money::zero($amount->currency);
    }

    /**
     * What the buyer of the order owes at `$at`: its instalments due, less what was paid.
     *
     * @throws PaymentPlanRefused when the order has no plan
     */
    public function amountDue(string $orderNumber, DateTimeImmutable $at): Money
    {
        return $this->get($orderNumber)->amountDue($at);
    }

    /**
     * Defaults the plans still unpaid after their correction period, up to `$limit` of them, and gives their deferred
     * sales up, releasing the goods put aside. What was paid is the application's to refund or keep, as its conditions
     * of sale say. A plan with a payment under way waits for its outcome.
     *
     * @return list<string> the numbers of the orders whose plan defaulted
     */
    public function lapse(DateTimeImmutable $at, int $limit = self::MAX_BATCH): array
    {
        $limit = max(1, $limit);
        $lapsed = [];

        // Read past the limit: the plans waiting for a payment must not hold the others back.
        foreach ($this->plans->pastCorrection($at, self::MAX_BATCH) as $late) {
            if (!$this->lapsed($late->orderNumber, $at)) {
                continue;
            }

            $lapsed[] = $late->orderNumber;

            if (\count($lapsed) === $limit) {
                break;
            }
        }

        return $lapsed;
    }

    /**
     * Gives the plan up, and its deferred sale. What was paid, and the order itself, are the application's to refund
     * and cancel.
     *
     * @throws PaymentPlanRefused when the order has no plan, or it is closed
     */
    public function cancel(string $orderNumber, DateTimeImmutable $at): PaymentPlan
    {
        $plan = $this->get($orderNumber);
        $events = $plan->cancel($at);
        $this->plans->update($plan);
        $this->closeSale($orderNumber, $at);
        $this->publish($events);

        return $plan;
    }

    public function find(string $orderNumber): ?PaymentPlan
    {
        return $this->plans->find($orderNumber);
    }

    /**
     * Whether the order is held as it is: its plan is active, so neither its lines nor its total change before the
     * last instalment. The core asks it before each change of an order.
     */
    #[Override]
    public function isFrozen(string $orderNumber): bool
    {
        $plan = $this->plans->find($orderNumber);

        return $plan instanceof PaymentPlan && !$plan->status()->isClosed();
    }

    /**
     * Reads what the order's payments hold into its deferred sale and its plan. The events are for once the plan is
     * stored: a listener finds it as they left it.
     *
     * @return list<PaymentPlanEvent>
     */
    private function follow(PaymentPlan $plan, Order $order, DateTimeImmutable $at): array
    {
        $this->sales->recordPayments($order, $at);

        return $plan->recordPaid($this->payments->summary($order)->net(), $at);
    }

    /**
     * Whether the plan defaulted: it is read again, since the buyer may have paid while the batch ran.
     */
    private function lapsed(string $orderNumber, DateTimeImmutable $at): bool
    {
        $plan = $this->get($orderNumber);
        $correctBy = $plan->correctBy();

        if (!$correctBy instanceof DateTimeImmutable || $correctBy >= $at || [] !== $this->underWay($orderNumber)) {
            return false;
        }

        $events = $plan->default($at);

        try {
            $this->plans->update($plan);
        } catch (PaymentPlanChanged) {
            return false;
        }

        $this->closeSale($orderNumber, $at);
        $this->publish($events);

        return true;
    }

    /**
     * @param list<Money> $amounts
     */
    private function isSplitInto(PaymentPlan $plan, array $amounts): bool
    {
        return \count($plan->instalments) === \count($amounts)
            && array_all($plan->instalments, static fn (Instalment $instalment, int $index): bool => $instalment->amount->equals($amounts[$index]));
    }

    /**
     * @return array<int, Payment> the order's payments that may still bring money
     */
    private function underWay(string $orderNumber): array
    {
        return array_filter(
            $this->orderPayments->forOrder($orderNumber),
            static fn (Payment $payment): bool => $payment->counts() && !$payment->wasCaptured(),
        );
    }

    private function closeSale(string $orderNumber, DateTimeImmutable $at): void
    {
        $sale = $this->sales->find($orderNumber);

        if ($sale instanceof DeferredSale && !$sale->state()->isClosed()) {
            $this->sales->cancel($orderNumber, $at);
        }
    }

    private function get(string $orderNumber): PaymentPlan
    {
        return $this->plans->find($orderNumber) ?? throw PaymentPlanRefused::because(\sprintf('The order %s is not paid in instalments.', PaymentPlanRefused::excerpt($orderNumber)));
    }

    /**
     * @param list<PaymentPlanEvent> $events
     */
    private function publish(array $events): void
    {
        foreach ($events as $event) {
            $this->events?->dispatch($event);
        }
    }
}
