<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceSubscriptionBundle\Application\Gifts;
use Phil\CommerceSubscriptionBundle\Application\OfferSellables;
use Phil\CommerceSubscriptionBundle\Application\PriceIncreases;
use Phil\CommerceSubscriptionBundle\Application\SubscriptionFacts;
use Phil\CommerceSubscriptionBundle\Application\Subscriptions;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionEnded;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionEvent;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionPaymentFailed;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionRenewed;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionStarted;
use Phil\CommerceSubscriptionBundle\Domain\Gift\GiftRenewal;
use Phil\CommerceSubscriptionBundle\Domain\Model\Offer;
use Phil\CommerceSubscriptionBundle\Domain\Model\Subscription;
use Phil\CommerceSubscriptionBundle\Domain\Offer\BillingUnit;
use Phil\CommerceSubscriptionBundle\Domain\Subscription\SubscriptionEnding;
use Phil\CommerceSubscriptionBundle\Domain\Subscription\SubscriptionState;
use Phil\CommerceSubscriptionBundle\Domain\ValueObject\BillingPeriod;
use Phil\CommerceSubscriptionBundle\Tests\Unit\Support\InMemoryGifts;
use Phil\CommerceSubscriptionBundle\Tests\Unit\Support\InMemoryOffers;
use Phil\CommerceSubscriptionBundle\Tests\Unit\Support\InMemorySubscriptions;
use Phil\CommerceSubscriptionBundle\Tests\Unit\Support\Offers;
use Phil\CommerceSubscriptionBundle\Tests\Unit\Support\RecordingDispatcher;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Subscriptions::class)]
#[CoversClass(SubscriptionFacts::class)]
#[CoversClass(Gifts::class)]
#[CoversClass(PriceIncreases::class)]
#[CoversClass(SubscriptionEvent::class)]
#[CoversClass(SubscriptionStarted::class)]
#[CoversClass(SubscriptionRenewed::class)]
#[CoversClass(SubscriptionPaymentFailed::class)]
#[CoversClass(SubscriptionEnded::class)]
final class SubscriptionEventsTest extends TestCase
{
    private InMemoryOffers $offers;

    private InMemorySubscriptions $repository;

    private RecordingDispatcher $dispatcher;

    private Subscriptions $subscriptions;

    protected function setUp(): void
    {
        $this->offers = new InMemoryOffers(Offers::free(), Offers::pro(), Offers::team(), $this->monthly('basic', 1, 500), $this->monthly('plus', 3, 1_500));
        $this->repository = new InMemorySubscriptions();
        $this->dispatcher = new RecordingDispatcher();
        $this->subscriptions = new Subscriptions($this->offers, $this->repository, $this->modifier(), 2, 7, null, true, null, $this->dispatcher);
    }

    /**
     * A subscription is started in the state it starts in: waiting for its first payment, in its trial, or active
     * when free.
     */
    public function testASubscriptionIsStartedInItsState(): void
    {
        foreach (['team' => SubscriptionState::Pending, 'pro' => SubscriptionState::Trialing, 'free' => SubscriptionState::Active] as $offer => $state) {
            $subscription = $this->subscriptions->subscribe('account-'.$offer, $offer, $this->at('2026-01-01'));

            self::assertEquals([new SubscriptionStarted($subscription->id, 'account-'.$offer, $offer, $state, $this->at('2026-01-01'))], $this->heard());
        }
    }

    /**
     * The first period paid is a renewal at 1, the next one at 2; ordering tells nothing.
     */
    public function testEachPeriodPaidIsARenewal(): void
    {
        $subscription = $this->started('team', '2026-01-01');

        $this->subscriptions->order($subscription, 'O-1', null, $this->at('2026-01-01'));
        self::assertSame([], $this->heard());

        $this->subscriptions->paid($subscription, 'O-1', $this->at('2026-01-02'));
        self::assertEquals([new SubscriptionRenewed($subscription->id, 'account-1', 'team', 1, $this->at('2027-01-02'), 'O-1', $this->at('2026-01-02'))], $this->heard());

        $this->subscriptions->order($subscription, 'O-2', null, $this->at('2027-01-02'));
        $this->subscriptions->paid($subscription, 'O-2', $this->at('2027-01-03'));

        $renewed = $this->heard();

        self::assertEquals([new SubscriptionRenewed($subscription->id, 'account-1', 'team', 2, $this->at('2028-01-02'), 'O-2', $this->at('2027-01-03'))], $renewed);
        self::assertInstanceOf(SubscriptionRenewed::class, $renewed[0]);
        self::assertEquals($this->at('2027-01-03'), $renewed[0]->occurredAt());
    }

    /**
     * Each failed payment is told with how many failed since the last payment; the last one allowed ends the
     * subscription for it.
     */
    public function testFailedPaymentsEndTheSubscriptionForThem(): void
    {
        $subscription = $this->paid('team', '2026-01-01');
        $this->subscriptions->order($subscription, 'O-2', null, $this->at('2027-01-01'));

        $this->subscriptions->paymentFailed($subscription, 'O-2', $this->at('2027-01-02'));
        self::assertEquals([new SubscriptionPaymentFailed($subscription->id, 'account-1', 'team', 'O-2', 1, $this->at('2027-01-02'))], $this->heard());

        $this->subscriptions->paymentFailed($subscription, 'O-2', $this->at('2027-01-05'));
        self::assertEquals([
            new SubscriptionPaymentFailed($subscription->id, 'account-1', 'team', 'O-2', 2, $this->at('2027-01-05')),
            new SubscriptionEnded($subscription->id, 'account-1', 'team', SubscriptionEnding::PaymentFailed, $this->at('2027-01-05')),
        ], $this->heard());
    }

    /**
     * A subscription cancelled while its payment was in flight ends at that payment's failure, for it.
     */
    public function testACancelledSubscriptionEndsAtItsFailedPayment(): void
    {
        $subscription = $this->paid('team', '2026-01-01');
        $this->subscriptions->order($subscription, 'O-2', null, $this->at('2027-01-01'));
        $this->subscriptions->cancel($subscription, $this->at('2027-01-01'));
        self::assertSame([], $this->heard());

        $this->subscriptions->paymentFailed($subscription, 'O-2', $this->at('2027-01-02'));

        self::assertEquals([
            new SubscriptionPaymentFailed($subscription->id, 'account-1', 'team', 'O-2', 1, $this->at('2027-01-02')),
            new SubscriptionEnded($subscription->id, 'account-1', 'team', SubscriptionEnding::PaymentFailed, $this->at('2027-01-02')),
        ], $this->heard());
    }

    /**
     * Cancelled with a period paid, a subscription ends when the sweep finds that period over; with nothing paid, at
     * once.
     */
    public function testACancellationEndsTheSubscription(): void
    {
        $paid = $this->paid('basic', '2026-01-01');
        $this->subscriptions->cancel($paid, $this->at('2026-01-10'));
        self::assertSame([], $this->heard());

        $this->subscriptions->sweep($this->at('2026-02-01'));
        self::assertEquals([new SubscriptionEnded($paid->id, 'account-1', 'basic', SubscriptionEnding::Cancelled, $this->at('2026-02-01'))], $this->heard());

        $pending = $this->started('team', '2026-03-01', 'account-2');
        $this->subscriptions->cancel($pending, $this->at('2026-03-02'));
        self::assertEquals([new SubscriptionEnded($pending->id, 'account-2', 'team', SubscriptionEnding::Cancelled, $this->at('2026-03-02'))], $this->heard());
    }

    /**
     * The sweep ends a subscription never paid as abandoned, and renews a free one without an order.
     */
    public function testTheSweepAbandonsAndRenews(): void
    {
        $pending = $this->started('team', '2026-01-01');
        $free = $this->started('free', '2026-01-01', 'account-2');

        self::assertSame([$pending], $this->subscriptions->sweep($this->at('2026-01-05')));
        self::assertSame([], $this->heard());

        $this->subscriptions->sweep($this->at('2026-02-01'));

        self::assertEquals([
            new SubscriptionEnded($pending->id, 'account-1', 'team', SubscriptionEnding::Abandoned, $this->at('2026-02-01')),
            new SubscriptionRenewed($free->id, 'account-2', 'free', 2, $this->at('2026-03-01'), null, $this->at('2026-02-01')),
        ], $this->heard());
    }

    /**
     * A subscription the sweep refuses tells nothing.
     */
    public function testARefusedStepTellsNothing(): void
    {
        $subscription = $this->paid('basic', '2026-01-01');
        $this->offers->remove('basic');
        $refused = [];

        $this->subscriptions->sweep($this->at('2026-02-01'), static function (Subscription $subscription) use (&$refused): void {
            $refused[] = $subscription;
        });

        self::assertSame([$subscription], $refused);
        self::assertSame([], $this->heard());
    }

    /**
     * A change of tier paid within a period adds no period when the new tier's period is the same, one when it is
     * another; its failed payment only gives the change up.
     */
    public function testAChangeOfTierRenewsOnlyWhenItStartsAPeriod(): void
    {
        $subscription = $this->paid('basic', '2026-01-01');

        $this->subscriptions->changeNow($subscription, 'plus', 'C-1', null, $this->at('2026-01-10'));
        $this->subscriptions->paymentFailed($subscription, 'C-1', $this->at('2026-01-10'));
        $this->subscriptions->changeNow($subscription, 'plus', 'C-2', null, $this->at('2026-01-11'));
        $this->subscriptions->paid($subscription, 'C-2', $this->at('2026-01-11'));
        self::assertSame([], $this->heard());

        $this->subscriptions->changeNow($subscription, 'team', 'C-3', null, $this->at('2026-01-12'));
        $this->subscriptions->paid($subscription, 'C-3', $this->at('2026-01-12'));

        self::assertEquals([new SubscriptionRenewed($subscription->id, 'account-1', 'team', 2, $this->at('2027-01-12'), 'C-3', $this->at('2026-01-12'))], $this->heard());
    }

    /**
     * A redeemed gift starts its beneficiary's subscription, active at once.
     */
    public function testARedeemedGiftStartsASubscription(): void
    {
        $stored = new InMemoryGifts();
        $gifts = new Gifts($this->offers, $stored, $this->repository, new OrderModifier([new OfferSellables($this->offers, $this->repository, $stored)], [], []), 30, null, $this->dispatcher);
        $gift = $gifts->buy('buyer-1', 'pro', 3, GiftRenewal::BuyerPays, $this->at('2026-04-01'));
        $gifts->order($gift, 'G-1', null, $this->at('2026-04-01'));
        $code = $gifts->paid($gift, 'G-1', $this->at('2026-04-02'));
        self::assertSame([], $this->heard());

        $subscription = $gifts->redeem($code, 'friend-1', $this->at('2026-04-03'));

        self::assertEquals([new SubscriptionStarted($subscription->id, 'friend-1', 'pro', SubscriptionState::Active, $this->at('2026-04-03'))], $this->heard());
    }

    /**
     * Refusing a price increase ends a subscription past due at once, and tells it; an active one ends later, at the
     * sweep.
     */
    public function testARefusedIncreaseEndsASubscriptionPastDue(): void
    {
        $increases = new PriceIncreases($this->offers, $this->repository, 30, 90, 30, null, $this->dispatcher);
        $active = $this->paid('basic', '2026-01-15');
        $pastDue = $this->paid('basic', '2026-01-15', 'account-2');
        $increases->announce('basic', Money::of(700, Currency::of('CAD')), $this->at('2026-03-01'), $this->at('2026-01-20'));
        $increases->noticeSent($active, $this->at('2026-01-20'));
        $increases->noticeSent($pastDue, $this->at('2026-01-20'));

        $this->subscriptions->order($pastDue, 'O-2', null, $this->at('2026-02-15'));
        $this->subscriptions->paymentFailed($pastDue, 'O-2', $this->at('2026-02-15'));

        $this->dispatcher->take();

        $increases->refuse($active, $this->at('2026-02-16'));
        self::assertSame([], $this->heard());

        $increases->refuse($pastDue, $this->at('2026-02-16'));
        self::assertEquals([new SubscriptionEnded($pastDue->id, 'account-2', 'basic', SubscriptionEnding::Cancelled, $this->at('2026-02-16'))], $this->heard());
    }

    /**
     * Without an event dispatcher, a refusal that ends a subscription tells no one, and still ends it.
     */
    public function testARefusalEndsASubscriptionWithoutADispatcher(): void
    {
        $increases = new PriceIncreases($this->offers, $this->repository);
        $subscription = $this->paid('basic', '2026-01-15');
        $increases->announce('basic', Money::of(700, Currency::of('CAD')), $this->at('2026-03-01'), $this->at('2026-01-20'));
        $increases->noticeSent($subscription, $this->at('2026-01-20'));

        $this->subscriptions->order($subscription, 'O-2', null, $this->at('2026-02-15'));
        $this->subscriptions->paymentFailed($subscription, 'O-2', $this->at('2026-02-15'));

        $increases->refuse($subscription, $this->at('2026-02-16'));

        self::assertSame(SubscriptionState::Ended, $subscription->state());
    }

    /**
     * The events dispatched since, each read whole: an event that left a field of its parent unset fails here.
     *
     * @return list<object>
     */
    private function heard(): array
    {
        $events = $this->dispatcher->take();

        foreach ($events as $event) {
            self::assertInstanceOf(SubscriptionEvent::class, $event);
            self::assertNotSame('', $event->subscriptionId.$event->subscriber.$event->offerCode);
            self::assertInstanceOf(DateTimeImmutable::class, $event->occurredAt());
        }

        return $events;
    }

    private function started(string $offer, string $at, string $subscriber = 'account-1'): Subscription
    {
        $subscription = $this->subscriptions->subscribe($subscriber, $offer, $this->at($at));
        $this->dispatcher->take();

        return $subscription;
    }

    private function paid(string $offer, string $at, string $subscriber = 'account-1'): Subscription
    {
        $subscription = $this->started($offer, $at, $subscriber);
        $this->subscriptions->order($subscription, 'O-'.$subscriber, null, $this->at($at));
        $this->subscriptions->paid($subscription, 'O-'.$subscriber, $this->at($at));

        $this->dispatcher->take();

        return $subscription;
    }

    private function modifier(): OrderModifier
    {
        return new OrderModifier([new OfferSellables($this->offers, $this->repository)], [], []);
    }

    private function monthly(string $code, int $rank, int $price): Offer
    {
        return Offer::create($code, 'studio', $rank, ucfirst($code), Money::of($price, Currency::of('CAD')), BillingPeriod::of(BillingUnit::Month), 0, 'digital', ['projects:3']);
    }

    private function at(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date.' 00:00:00 UTC');
    }
}
