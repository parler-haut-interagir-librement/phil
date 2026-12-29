<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Payment\PaymentState;
use Phil\CommerceBundle\Domain\Repository\PaymentRepository;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionEvent;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionStarted;
use Phil\CommerceSubscriptionBundle\Domain\Exception\SubscriptionRefused;
use Phil\CommerceSubscriptionBundle\Domain\Model\Offer;
use Phil\CommerceSubscriptionBundle\Domain\Model\Subscription;
use Phil\CommerceSubscriptionBundle\Domain\Repository\OfferRepository;
use Phil\CommerceSubscriptionBundle\Domain\Repository\SubscriptionRepository;
use Phil\CommerceSubscriptionBundle\Domain\Subscription\SubscriptionEnding;
use Phil\CommerceSubscriptionBundle\Domain\Subscription\SubscriptionState;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Throwable;

/**
 * Subscriptions from start to end, each period paid by an order of the core.
 *
 * The application keeps the loop: `sweep()` once in a while, an order for each subscription it returns, a payment of
 * that order through the core, then `paid()` or `paymentFailed()` when the payment is confirmed or refused. Nothing
 * is committed here.
 *
 * Each change of a subscription made here is told to `FeatureAccess`, when given, so that the features it grants are
 * read again.
 *
 * A change of tier takes effect at the next renewal with `changeTo()`, or at once with `changeNow()`, prorated. A
 * change to a lower tier waits for the next renewal unless `$immediateDowngrades` is set.
 *
 * Each order placed here freezes the subscription's delivery address, when it has one and `DeliveryAddresses` is
 * given: the order keeps that copy whatever the subscriber changes afterwards.
 *
 * Each subscription started, renewed, whose payment failed or that ended is told to the event dispatcher, when given,
 * by a `SubscriptionEvent`.
 */
final readonly class Subscriptions
{
    /** One period per order: the line's quantity, and the quantity it is priced for. */
    private const int ONE_PERIOD = 1;

    /**
     * @param int                    $abandonPendingAfterDays how long a subscription whose first period was never paid stays pending
     *                                                        before the sweep ends it
     * @param bool                   $immediateDowngrades     whether `changeNow()` changes to a lower tier at once too, rather than at
     *                                                        the next renewal
     * @param PaymentRepository|null $payments                the payments of the core: with them, the sweep never gives up an order
     *                                                        whose payment holds money or may still take it
     * @param int                    $unpaidAfterDays         how long a renewal or a change of tier awaits its payment before the sweep
     *                                                        counts it as failed
     * @param int                    $endPastDueAfterDays     how long a subscription stays past due before the sweep ends it
     */
    public function __construct(
        private OfferRepository $offers,
        private SubscriptionRepository $subscriptions,
        private OrderModifier $orders,
        private int $paymentAttempts,
        private int $abandonPendingAfterDays = 7,
        private ?FeatureAccess $access = null,
        private bool $immediateDowngrades = false,
        private ?DeliveryAddresses $addresses = null,
        private ?EventDispatcherInterface $dispatcher = null,
        private ?PaymentRepository $payments = null,
        private int $unpaidAfterDays = 7,
        private int $endPastDueAfterDays = 30,
    ) {
    }

    public function subscribe(string $subscriber, string $offerCode, DateTimeImmutable $at): Subscription
    {
        $subscription = Subscription::start($this->offer($offerCode), $subscriber, $at);
        $this->subscriptions->add($subscription);
        $this->changed($subscription);
        $this->tell([new SubscriptionStarted($subscription->id, $subscription->subscriber, $subscription->offerCode(), $subscription->state(), $at)]);

        return $subscription;
    }

    /**
     * Places the order of the subscription's next period, at the renewal tier's current price — or the price the
     * subscription keeps through an increase not yet applying to it —, and records it as awaited. The application
     * stores the order and starts its payment. The order's line is `subscription:<id>`, which sells the renewal tier
     * even once withdrawn from sale.
     *
     * @param string|null $taxZone the subscriber's tax zone, as the core's tax rates name it
     */
    public function order(Subscription $subscription, string $orderNumber, ?string $taxZone, DateTimeImmutable $at): Order
    {
        if (!$subscription->isDue($at)) {
            throw SubscriptionRefused::notDue($subscription->id);
        }

        $order = $this->place($subscription, $orderNumber, $taxZone, $at);
        $reference = $this->reference($subscription);
        $subscription->awaitPayment($orderNumber, $at, OrderedLine::base($order, $reference), OrderedLine::credit($order, $reference));

        return $order;
    }

    /**
     * Changes tier now rather than at the next renewal, and returns the order to pay, or `null` when nothing is
     * ordered now:
     *
     * - **an active subscription** gets an order of the new tier, prorated: the unused part of the period is credited,
     *   and, within the same period, the new tier is charged for the time left. Its payment, confirmed with `paid()`,
     *   applies the change; its failure, reported with `paymentFailed()`, gives the change up. An order whose total is
     *   zero — a credit that covers it — is confirmed with `paid()` at once;
     * - **a trial** switches tier without an order, and keeps its end;
     * - **a period already over**, the day of the renewal, renews at the new tier, at its whole price;
     * - **a lower tier**, unless `$immediateDowngrades` is set, and the current tier, which takes a change back, wait
     *   for the next renewal, as `changeTo()` does.
     *
     * A pending subscription not ordered yet gets its first period ordered at the new tier; one past due, cancelled or
     * awaiting an order is refused, and so is one paid for several periods, as a gift may be, until its last one starts.
     *
     * @param string|null $taxZone the subscriber's tax zone, as the core's tax rates name it
     *
     * @throws SubscriptionRefused when the tier cannot be changed now
     */
    public function changeNow(Subscription $subscription, string $offerCode, string $orderNumber, ?string $taxZone, DateTimeImmutable $at): ?Order
    {
        $offer = $this->offer($offerCode);
        $current = $this->offer($subscription->offerCode());

        if ($offer->code === $current->code || ($offer->rank < $current->rank && !$this->immediateDowngrades)) {
            $subscription->changeTo($offer);

            return null;
        }

        if (SubscriptionState::Trialing === $subscription->state()) {
            $subscription->switchDuringTrial($offer);
            $this->changed($subscription);

            return null;
        }

        if ($subscription->isDue($at)) {
            $subscription->changeTo($offer);

            return $this->order($subscription, $orderNumber, $taxZone, $at);
        }

        $subscription->startImmediateChange($offer, $at);

        try {
            $order = $this->place($subscription, $orderNumber, $taxZone, $at);
        } catch (Throwable $throwable) {
            $subscription->abandonChange();

            throw $throwable;
        }

        $reference = $this->reference($subscription);
        $subscription->awaitChangePayment($orderNumber, OrderedLine::base($order, $reference), OrderedLine::credit($order, $reference));

        return $order;
    }

    public function paid(Subscription $subscription, string $orderNumber, DateTimeImmutable $at): void
    {
        $before = SubscriptionFacts::before($subscription);
        $subscription->paid($orderNumber, $this->offer($subscription->renewalOfferCode())->period, $at);
        $this->changed($subscription);
        $this->tell($before->since($subscription, $at, $orderNumber));
    }

    public function paymentFailed(Subscription $subscription, string $orderNumber, DateTimeImmutable $at): void
    {
        $before = SubscriptionFacts::before($subscription);
        $subscription->paymentFailed($orderNumber, $this->paymentAttempts, $at);
        $this->changed($subscription);
        $this->tell($before->since($subscription, $at, $orderNumber));
    }

    public function cancel(Subscription $subscription, DateTimeImmutable $at): void
    {
        $before = SubscriptionFacts::before($subscription);
        $subscription->cancel($at);
        $this->changed($subscription);
        $this->tell($before->since($subscription, $at));
    }

    public function resume(Subscription $subscription): void
    {
        $subscription->resume();
    }

    public function changeTo(Subscription $subscription, string $offerCode): void
    {
        $subscription->changeTo($this->offer($offerCode));
    }

    /**
     * Gives up the orders left unpaid for longer than the configured days, ends the subscriptions past due or pending
     * for too long and those cancelled at the end of a period now over, renews the free ones, and returns those whose
     * next period must be ordered.
     *
     * An unpaid order counts as a failed payment, told by `SubscriptionPaymentFailed`: the renewal falls past due, its
     * order still awaited, and a change of tier is dropped. An order whose payment holds money, or whose charge
     * without the buyer has no outcome yet, is left as it is, and handed to `$refused`.
     *
     * One subscription the sweep cannot handle — its offer gone, a state it refuses — never stops the others: it is
     * handed to `$refused`, when given, and skipped. `$limit` caps each of the four kinds, for a sweep run in
     * batches; what is left is read by the next run.
     *
     * @param (callable(Subscription, SubscriptionRefused): void)|null $refused
     *
     * @return list<Subscription>
     */
    public function sweep(DateTimeImmutable $at, ?callable $refused = null, ?int $limit = null): array
    {
        $due = [];
        $this->giveUpUnpaid($at, $refused, $limit);

        foreach ($this->subscriptions->pendingCreatedBefore($at->modify(\sprintf('-%d days', $this->abandonPendingAfterDays)), $limit) as $subscription) {
            $this->attempt($subscription, $refused, $at, function () use ($subscription, $at): void {
                $this->refuseWhenMoneyMayCome($subscription);
                $subscription->abandon($at);
            }, SubscriptionEnding::Abandoned);
        }

        foreach ($this->subscriptions->periodOverBy($at, $limit) as $subscription) {
            $this->attempt($subscription, $refused, $at, function () use ($subscription, $at, &$due): void {
                if ($subscription->expire($at) || !$subscription->isDue($at)) {
                    return;
                }

                $offer = $this->offer($subscription->renewalOfferCode());

                if ($offer->isFree() && $subscription->grantsAccess()) {
                    $subscription->renewFree($offer->period, $at);

                    return;
                }

                $due[] = $subscription;
            }, SubscriptionEnding::Cancelled);
        }

        foreach ($this->subscriptions->pendingWithoutOrder($limit) as $subscription) {
            if ($subscription->isDue($at)) {
                $due[] = $subscription;
            }
        }

        return $due;
    }

    /**
     * Reads on until `$limit` subscriptions are given up: one refused at every sweep would otherwise keep its place in
     * the batch, and those behind it their access.
     *
     * @param (callable(Subscription, SubscriptionRefused): void)|null $refused
     */
    private function giveUpUnpaid(DateTimeImmutable $at, ?callable $refused, ?int $limit): void
    {
        $unpaidBefore = $at->modify(\sprintf('-%d days', $this->unpaidAfterDays));
        $pastDueBefore = $at->modify(\sprintf('-%d days', $this->endPastDueAfterDays));
        $givenUp = 0;
        $lastId = null;

        do {
            $unpaid = $this->subscriptions->unpaidSince($unpaidBefore, $pastDueBefore, $limit, $lastId);

            foreach ($unpaid as $subscription) {
                $lastId = $subscription->id;
                $orderNumber = $subscription->awaitedOrder();
                $done = false;

                $this->attempt($subscription, $refused, $at, function () use ($subscription, $at, &$done): void {
                    $this->refuseWhenMoneyMayCome($subscription);
                    $done = $subscription->giveUpPayment($this->paymentAttempts, $at);
                }, SubscriptionEnding::PaymentFailed, $orderNumber);

                if ($done && ++$givenUp === $limit) {
                    return;
                }
            }
        } while (null !== $limit && [] !== $unpaid);
    }

    /**
     * A payment page left behind stays processing for ever, and does not count: only a charge without the buyer does.
     */
    private function refuseWhenMoneyMayCome(Subscription $subscription): void
    {
        $orderNumber = $subscription->awaitedOrder();

        if (null === $orderNumber) {
            return;
        }

        $payments = $this->payments?->forOrder($orderNumber) ?? [];

        if (array_any($payments, static fn (Payment $payment): bool => \in_array($payment->state(), [PaymentState::Authorized, PaymentState::Completed, PaymentState::Disputed], true))) {
            throw SubscriptionRefused::paymentNotReported($subscription->id, $orderNumber);
        }

        if (array_any($payments, static fn (Payment $payment): bool => null !== $payment->chargeKey() && \in_array($payment->state(), [PaymentState::New, PaymentState::Processing], true))) {
            throw SubscriptionRefused::chargeUnderWay($subscription->id, $orderNumber);
        }
    }

    /**
     * @param (callable(Subscription, SubscriptionRefused): void)|null $refused
     * @param callable(): mixed                                        $step
     */
    private function attempt(Subscription $subscription, ?callable $refused, DateTimeImmutable $at, callable $step, SubscriptionEnding $ending, ?string $orderNumber = null): void
    {
        $before = SubscriptionFacts::before($subscription);

        try {
            $step();
            $this->changed($subscription);
            $this->tell($before->since($subscription, $at, $orderNumber, $ending));
        } catch (SubscriptionRefused $subscriptionRefused) {
            if (null !== $refused) {
                $refused($subscription, $subscriptionRefused);
            }
        }
    }

    /**
     * The order of one period of the renewal tier, the line `subscription:<id>`, prorated and taxed by the core.
     */
    private function place(Subscription $subscription, string $orderNumber, ?string $taxZone, DateTimeImmutable $at): Order
    {
        $order = Order::open($orderNumber, $this->offer($subscription->renewalOfferCode())->price->currency);
        $subscription->releaseKeptPrice($at);
        $this->orders->add($order, $this->reference($subscription), self::ONE_PERIOD, PricingContext::of(self::ONE_PERIOD, $at));
        $this->orders->changeTaxZone($order, $taxZone);
        $this->orders->place($order, $at);
        $this->addresses?->freeze($subscription, $orderNumber, $at);

        return $order;
    }

    private function reference(Subscription $subscription): SellableReference
    {
        return SellableReference::of(OfferSellables::SUBSCRIPTION_TYPE, $subscription->id);
    }

    private function changed(Subscription $subscription): void
    {
        $this->access?->forget($subscription->subscriber);
    }

    /**
     * @param list<SubscriptionEvent> $events
     */
    private function tell(array $events): void
    {
        foreach ($events as $event) {
            $this->dispatcher?->dispatch($event);
        }
    }

    private function offer(string $code): Offer
    {
        return $this->offers->find($code) ?? throw SubscriptionRefused::unknownOffer($code);
    }
}
