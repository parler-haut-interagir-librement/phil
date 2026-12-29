<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Payment\PaymentState;
use Phil\CommerceBundle\Domain\ValueObject\SavedPaymentMethod;
use Phil\CommerceSubscriptionBundle\Application\FeatureAccess;
use Phil\CommerceSubscriptionBundle\Application\OfferSellables;
use Phil\CommerceSubscriptionBundle\Application\Subscriptions;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionEnded;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionPaymentFailed;
use Phil\CommerceSubscriptionBundle\Domain\Exception\SubscriptionRefused;
use Phil\CommerceSubscriptionBundle\Domain\Model\Offer;
use Phil\CommerceSubscriptionBundle\Domain\Model\Subscription;
use Phil\CommerceSubscriptionBundle\Domain\Offer\BillingUnit;
use Phil\CommerceSubscriptionBundle\Domain\Subscription\SubscriptionEnding;
use Phil\CommerceSubscriptionBundle\Domain\Subscription\SubscriptionState;
use Phil\CommerceSubscriptionBundle\Domain\ValueObject\BillingPeriod;
use Phil\CommerceSubscriptionBundle\Tests\Unit\Support\InMemoryOffers;
use Phil\CommerceSubscriptionBundle\Tests\Unit\Support\InMemoryPayments;
use Phil\CommerceSubscriptionBundle\Tests\Unit\Support\InMemorySubscriptions;
use Phil\CommerceSubscriptionBundle\Tests\Unit\Support\Offers;
use Phil\CommerceSubscriptionBundle\Tests\Unit\Support\RecordingDispatcher;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * An order nobody pays, and nobody reports as failed, no longer keeps the access open: the sweep gives it up.
 */
#[CoversClass(Subscriptions::class)]
#[CoversClass(Subscription::class)]
#[CoversClass(SubscriptionRefused::class)]
final class UnpaidSubscriptionsTest extends TestCase
{
    private InMemoryOffers $offers;

    private InMemorySubscriptions $repository;

    private InMemoryPayments $payments;

    private RecordingDispatcher $dispatcher;

    private FeatureAccess $access;

    private Subscriptions $subscriptions;

    /** @var list<array{string, string}> the subscriptions the sweep refused, and why */
    private array $refusals = [];

    protected function setUp(): void
    {
        $this->offers = new InMemoryOffers(Offers::free(), Offers::pro(), Offers::team(), $this->monthly('basic', 1, 500), $this->monthly('plus', 3, 1_500));
        $this->repository = new InMemorySubscriptions();
        $this->payments = new InMemoryPayments();
        $this->dispatcher = new RecordingDispatcher();
        $this->access = new FeatureAccess($this->repository, $this->offers);
        $this->subscriptions = $this->module(3);
    }

    public function testAnUnpaidRenewalFallsPastDueThenEnds(): void
    {
        $subscription = $this->renewing('a');

        self::assertSame([], $this->sweep('2026-02-07 23:59:59'));
        $this->assertState(SubscriptionState::Active, $subscription);

        self::assertSame([], $this->sweep('2026-02-08'));
        $this->assertState(SubscriptionState::PastDue, $subscription);
        self::assertSame('R-a', $subscription->awaitedOrder(), 'the order can still be paid');
        self::assertEquals($this->at('2026-02-08'), $subscription->pastDueSince());
        self::assertEquals([new SubscriptionPaymentFailed($subscription->id, 'a', 'basic', 'R-a', 1, $this->at('2026-02-08'))], $this->dispatcher->take());

        $this->sweep('2026-03-09 23:59:59');
        $this->assertState(SubscriptionState::PastDue, $subscription);
        self::assertSame(1, $subscription->failedPayments(), 'an unpaid order is one failure, whatever the number of sweeps');
        self::assertSame([], $this->dispatcher->take());

        $this->sweep('2026-03-10');
        $this->assertState(SubscriptionState::Ended, $subscription);
        self::assertEquals([new SubscriptionEnded($subscription->id, 'a', 'basic', SubscriptionEnding::PaymentFailed, $this->at('2026-03-10'))], $this->dispatcher->take());
        self::assertSame([], $this->refusals);
    }

    public function testAnUnpaidEndOfTrialFallsPastDue(): void
    {
        $trial = $this->subscriptions->subscribe('a', 'pro', $this->at('2026-01-01'));
        $this->subscriptions->order($trial, 'R-a', null, $this->at('2026-01-15'));

        $this->sweep('2026-01-22');

        $this->assertState(SubscriptionState::PastDue, $trial);
    }

    /**
     * The renewal fell past due before its transfer arrived: the order is still awaited, and the period is granted.
     */
    public function testAPaymentThatArrivesWhilePastDueGrantsThePeriod(): void
    {
        $subscription = $this->renewing('a');
        $this->sweep('2026-02-08');

        $this->subscriptions->paid($subscription, 'R-a', $this->at('2026-02-20'));
        $this->assertState(SubscriptionState::Active, $subscription);

        $this->subscriptions->order($subscription, 'R-2', null, $this->at('2026-03-01'));
        $this->sweep('2026-03-07');
        $this->assertState(SubscriptionState::Active, $subscription, 'the next renewal has a delay of its own');
        $this->sweep('2026-03-08');
        $this->assertState(SubscriptionState::PastDue, $subscription);
    }

    public function testACancelledSubscriptionEndsWithItsUnpaidRenewal(): void
    {
        $subscription = $this->renewing('a');
        $this->subscriptions->cancel($subscription, $this->at('2026-02-02'));

        $this->sweep('2026-02-08');

        $this->assertState(SubscriptionState::Ended, $subscription);
    }

    /**
     * Leaving the payment page of a change of tier the day before the renewal used to skip every renewal to come.
     */
    public function testAnUnpaidChangeOfTierIsGivenUpAndTheRenewalComesDue(): void
    {
        $subscription = $this->changing('a', '2026-01-31');

        self::assertSame([], $this->sweep('2026-02-06 23:59:59'));
        self::assertNotNull($subscription->pendingChange());

        self::assertSame([$subscription], $this->sweep('2026-02-07'));
        self::assertNull($subscription->pendingChange());
        self::assertSame('basic', $subscription->offerCode());
        $this->assertState(SubscriptionState::Active, $subscription);
        self::assertSame([], $this->dispatcher->take());
    }

    public function testAnUnpaidChangeWithinThePeriodLeavesTheSubscriptionAsItWas(): void
    {
        $subscription = $this->changing('a', '2026-01-10');

        self::assertSame([], $this->sweep('2026-01-17'));
        self::assertNull($subscription->awaitedOrder());
        $this->assertState(SubscriptionState::Active, $subscription);

        self::assertNotNull($this->subscriptions->changeNow($subscription, 'plus', 'C-2', null, $this->at('2026-01-18')));
    }

    public function testACancelledSubscriptionEndsOnceItsUnpaidChangeIsGivenUp(): void
    {
        $subscription = $this->changing('a', '2026-01-31');
        $this->subscriptions->cancel($subscription, $this->at('2026-01-31'));

        self::assertSame([], $this->sweep('2026-02-07'));

        $this->assertState(SubscriptionState::Ended, $subscription);
        self::assertEquals([new SubscriptionEnded($subscription->id, 'a', 'basic', SubscriptionEnding::Cancelled, $this->at('2026-02-07'))], $this->dispatcher->take());
    }

    /**
     * The delays are the shop's, and one attempt allowed ends the subscription at the first delay.
     */
    public function testTheDelaysAreSet(): void
    {
        $this->subscriptions = $this->module(3, 2, 5);
        $subscription = $this->renewing('a');

        $this->sweep('2026-02-02 23:59:59');
        $this->assertState(SubscriptionState::Active, $subscription);
        $this->sweep('2026-02-03');
        $this->assertState(SubscriptionState::PastDue, $subscription);
        $this->sweep('2026-02-07 23:59:59');
        $this->assertState(SubscriptionState::PastDue, $subscription);
        $this->sweep('2026-02-08');
        $this->assertState(SubscriptionState::Ended, $subscription);

        $this->subscriptions = $this->module(1);
        $single = $this->renewing('b');
        $this->sweep('2026-02-08');
        $this->assertState(SubscriptionState::Ended, $single);
    }

    /**
     * A renewal whose payments keep failing without reaching the attempts allowed ends all the same.
     */
    public function testASubscriptionPastDueForTooLongEnds(): void
    {
        $subscription = $this->renewing('a');
        $this->subscriptions->paymentFailed($subscription, 'R-a', $this->at('2026-02-01'));
        $this->subscriptions->paymentFailed($subscription, 'R-a', $this->at('2026-02-20'));

        $this->sweep('2026-03-02 23:59:59');
        $this->assertState(SubscriptionState::PastDue, $subscription);
        $this->sweep('2026-03-03');
        $this->assertState(SubscriptionState::Ended, $subscription);
    }

    /**
     * Money captured or held is never dropped: the sweep reports the subscription the application forgot to tell.
     */
    #[TestWith(['captured'])]
    #[TestWith(['authorized'])]
    public function testAnOrderWhosePaymentHoldsMoneyIsReported(string $state): void
    {
        $subscription = $this->renewing('a');
        $payment = $this->transfer('R-a');

        if ('captured' === $state) {
            $payment->confirmReceived();
        } else {
            new ReflectionProperty(Payment::class, 'state')->setValue($payment, PaymentState::Authorized);
        }

        $this->sweep('2026-02-08');

        $this->assertState(SubscriptionState::Active, $subscription);
        self::assertSame([[$subscription->id, \sprintf('The order R-a of the subscription %s has a payment that holds money, never reported with paid().', $subscription->id)]], $this->refusals);
    }

    /**
     * A subscription past due keeps the same protection: its late payment is reported, never ended over.
     */
    public function testAPastDueSubscriptionWhoseLatePaymentHoldsMoneyIsReported(): void
    {
        $subscription = $this->renewing('a');
        $this->sweep('2026-02-08');
        $this->transfer('R-a')->confirmReceived();

        $this->sweep('2026-03-10');

        $this->assertState(SubscriptionState::PastDue, $subscription);
        self::assertCount(1, $this->refusals);
    }

    /**
     * A charge without the buyer whose answer was lost, or which the bank still settles, may take the money after the
     * sweep: the subscription waits for its outcome, past due or not.
     */
    #[TestWith([PaymentState::New])]
    #[TestWith([PaymentState::Processing])]
    public function testAChargeUnderWayIsNeverGivenUp(PaymentState $state): void
    {
        $subscription = $this->renewing('a');
        $this->sweep('2026-02-08');
        $charge = $this->charge('R-a', $state);

        $this->sweep('2026-03-10');

        $this->assertState(SubscriptionState::PastDue, $subscription);
        self::assertSame([[$subscription->id, \sprintf('The order R-a of the subscription %s has a charge without the buyer whose outcome is not known yet.', $subscription->id)]], $this->refusals);

        new ReflectionProperty(Payment::class, 'state')->setValue($charge, PaymentState::Failed);
        $this->sweep('2026-03-11');
        $this->assertState(SubscriptionState::Ended, $subscription);
    }

    /**
     * The first period of a subscription follows the same rule: paid and never told, it is not abandoned.
     */
    public function testAPendingSubscriptionWhosePaymentHoldsMoneyIsNotAbandoned(): void
    {
        $subscription = $this->subscriptions->subscribe('a', 'basic', $this->at('2026-01-01'));
        $this->subscriptions->order($subscription, 'F-a', null, $this->at('2026-01-01'));
        $this->transfer('F-a')->confirmReceived();

        $this->sweep('2026-01-20');

        $this->assertState(SubscriptionState::Pending, $subscription);
        self::assertCount(1, $this->refusals);
        $this->subscriptions->paid($subscription, 'F-a', $this->at('2026-01-20'));
        $this->assertState(SubscriptionState::Active, $subscription);
    }

    /**
     * A transfer that has not arrived follows the same delays, and so does a payment refunded in full.
     */
    #[TestWith([false])]
    #[TestWith([true])]
    public function testAPaymentThatHoldsNoMoneyWaitsNoLonger(bool $refunded): void
    {
        $subscription = $this->renewing('a');
        $transfer = $this->transfer('R-a');

        if ($refunded) {
            $transfer->confirmReceived();
            $transfer->recordOfflineRefund($transfer->refundable());
        }

        $this->sweep('2026-02-08');

        $this->assertState(SubscriptionState::PastDue, $subscription);
        self::assertSame([], $this->refusals);
    }

    /**
     * Rows written before the module noted when a wait began: the delay starts at the first sweep, nobody is cut off
     * at the update.
     */
    public function testAWaitWithoutADateStartsAtTheFirstSweep(): void
    {
        $waiting = $this->renewing('a');
        $pastDue = $this->renewing('b');
        $this->subscriptions->paymentFailed($pastDue, 'R-b', $this->at('2026-02-01'));
        new ReflectionProperty(Subscription::class, 'unpaidSince')->setValue($waiting, null);
        new ReflectionProperty(Subscription::class, 'pastDueSince')->setValue($pastDue, null);

        $this->sweep('2026-06-01');
        $this->assertState(SubscriptionState::Active, $waiting);
        $this->assertState(SubscriptionState::PastDue, $pastDue);

        $this->sweep('2026-06-08');
        $this->assertState(SubscriptionState::PastDue, $waiting);
        $this->sweep('2026-06-30 23:59:59');
        $this->assertState(SubscriptionState::PastDue, $pastDue);
        $this->sweep('2026-07-01');
        $this->assertState(SubscriptionState::Ended, $pastDue);
    }

    /**
     * Read in batches, the subscriptions refused at each sweep never take the place of those behind them.
     */
    public function testARefusedSubscriptionLeavesItsPlaceInTheBatch(): void
    {
        $refused = $this->renewing('a');
        $this->transfer('R-a')->confirmReceived();
        $second = $this->renewing('b');
        $third = $this->renewing('c');

        $this->subscriptions->sweep($this->at('2026-02-08'), limit: 1);

        self::assertSame([SubscriptionState::Active, SubscriptionState::PastDue, SubscriptionState::Active], [$refused->state(), $second->state(), $third->state()]);
    }

    /**
     * A wait only dated by the sweep is not given up: the batch goes on to the next one.
     */
    public function testAWaitJustDatedLeavesItsPlaceInTheBatch(): void
    {
        $undated = $this->renewing('a');
        new ReflectionProperty(Subscription::class, 'unpaidSince')->setValue($undated, null);
        $next = $this->renewing('b');

        $this->subscriptions->sweep($this->at('2026-02-08'), limit: 1);

        self::assertEquals($this->at('2026-02-08'), $undated->unpaidSince());
        $this->assertState(SubscriptionState::PastDue, $next);
    }

    public function testWithoutThePaymentsOfTheCoreTheDelayAloneCounts(): void
    {
        $this->subscriptions = new Subscriptions($this->offers, $this->repository, new OrderModifier([new OfferSellables($this->offers, $this->repository)], [], []), 3);
        $subscription = $this->renewing('a');

        $this->sweep('2026-02-08');

        $this->assertState(SubscriptionState::PastDue, $subscription);
    }

    /**
     * What the sweep changes is read again by `FeatureAccess`.
     */
    public function testTheAccessIsReadAgainOnceTheSubscriptionEnds(): void
    {
        $this->renewing('a');
        self::assertSame(['basic'], $this->access->features('a'));

        $this->sweep('2026-02-08');
        self::assertSame(['basic'], $this->access->features('a'));

        $this->sweep('2026-03-10');
        self::assertSame([], $this->access->features('a'));
    }

    /**
     * @return list<Subscription>
     */
    private function sweep(string $at): array
    {
        return $this->subscriptions->sweep($this->at($at), function (Subscription $subscription, SubscriptionRefused $refusal): void {
            $this->refusals[] = [$subscription->id, $refusal->getMessage()];
        });
    }

    /**
     * Paid for January, its February ordered on the 1st and never paid.
     */
    private function renewing(string $subscriber): Subscription
    {
        $subscription = $this->paidForJanuary($subscriber);
        $this->subscriptions->order($subscription, 'R-'.$subscriber, null, $this->at('2026-02-01'));

        return $subscription;
    }

    /**
     * Paid for January, a change to a higher tier ordered and never paid.
     */
    private function changing(string $subscriber, string $at): Subscription
    {
        $subscription = $this->paidForJanuary($subscriber);
        $this->subscriptions->changeNow($subscription, 'plus', 'C-1', null, $this->at($at));

        return $subscription;
    }

    private function paidForJanuary(string $subscriber): Subscription
    {
        $subscription = $this->subscriptions->subscribe($subscriber, 'basic', $this->at('2026-01-01'));
        $this->subscriptions->order($subscription, 'O-'.$subscriber, null, $this->at('2026-01-01'));
        $this->subscriptions->paid($subscription, 'O-'.$subscriber, $this->at('2026-01-01'));

        $this->dispatcher->take();

        return $subscription;
    }

    private function assertState(SubscriptionState $expected, Subscription $subscription, string $message = ''): void
    {
        self::assertSame($expected, $subscription->state(), $message);
    }

    private function transfer(string $orderNumber): Payment
    {
        $payment = Payment::declareOffline(Order::open($orderNumber, Currency::of('CAD')), 'transfer', Money::of(500, Currency::of('CAD')), $this->at('2026-02-01'));
        $this->payments->add($payment);

        return $payment;
    }

    private function charge(string $orderNumber, PaymentState $state): Payment
    {
        $charge = Payment::createOffSession(Order::open($orderNumber, Currency::of('CAD')), SavedPaymentMethod::of('stripe', 'cus_1', 'pm_1'), 'retry-1', Money::of(500, Currency::of('CAD')), $this->at('2026-03-09'));
        new ReflectionProperty(Payment::class, 'state')->setValue($charge, $state);
        $this->payments->add($charge);

        return $charge;
    }

    /**
     * The module with `$attempts` payments allowed, and the default delays unless given.
     */
    private function module(int $attempts, int ...$delays): Subscriptions
    {
        $orders = new OrderModifier([new OfferSellables($this->offers, $this->repository)], [], []);

        if ([] === $delays) {
            return new Subscriptions($this->offers, $this->repository, $orders, $attempts, access: $this->access, dispatcher: $this->dispatcher, payments: $this->payments);
        }

        return new Subscriptions($this->offers, $this->repository, $orders, $attempts, access: $this->access, dispatcher: $this->dispatcher, payments: $this->payments, unpaidAfterDays: $delays[0], endPastDueAfterDays: $delays[1]);
    }

    private function monthly(string $code, int $rank, int $price): Offer
    {
        return Offer::create($code, 'studio', $rank, ucfirst($code), Money::of($price, Currency::of('CAD')), BillingPeriod::of(BillingUnit::Month), 0, 'digital', [$code]);
    }

    private function at(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date.' UTC');
    }
}
