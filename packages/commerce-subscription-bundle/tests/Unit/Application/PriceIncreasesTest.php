<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceSubscriptionBundle\Application\FeatureAccess;
use Phil\CommerceSubscriptionBundle\Application\OfferSellables;
use Phil\CommerceSubscriptionBundle\Application\PriceIncreases;
use Phil\CommerceSubscriptionBundle\Application\PriceNotice;
use Phil\CommerceSubscriptionBundle\Application\Subscriptions;
use Phil\CommerceSubscriptionBundle\Domain\Exception\SubscriptionRefused;
use Phil\CommerceSubscriptionBundle\Domain\Model\Offer;
use Phil\CommerceSubscriptionBundle\Domain\Model\Subscription;
use Phil\CommerceSubscriptionBundle\Domain\Offer\BillingUnit;
use Phil\CommerceSubscriptionBundle\Domain\Subscription\SubscriptionState;
use Phil\CommerceSubscriptionBundle\Domain\ValueObject\BillingPeriod;
use Phil\CommerceSubscriptionBundle\Tests\Unit\Support\InMemoryOffers;
use Phil\CommerceSubscriptionBundle\Tests\Unit\Support\InMemorySubscriptions;
use Phil\CommerceSubscriptionBundle\Tests\Unit\Support\Offers;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(PriceIncreases::class)]
#[CoversClass(PriceNotice::class)]
#[CoversClass(Subscription::class)]
#[CoversClass(OfferSellables::class)]
#[CoversClass(Subscriptions::class)]
final class PriceIncreasesTest extends TestCase
{
    private InMemoryOffers $offers;

    private InMemorySubscriptions $repository;

    private Subscriptions $subscriptions;

    private PriceIncreases $increases;

    protected function setUp(): void
    {
        $this->offers = new InMemoryOffers(Offers::free(), Offers::pro(), Offers::team(), $this->monthly('basic', 0, 500));
        $this->repository = new InMemorySubscriptions();
        $this->subscriptions = new Subscriptions($this->offers, $this->repository, new OrderModifier([new OfferSellables($this->offers, $this->repository)], [], []), 3);
        $this->increases = new PriceIncreases($this->offers, $this->repository);
    }

    /**
     * Told on 10 February of an increase announced for 1 March, the subscriber pays the old price until 12 March, 30
     * days after the notice, and may refuse it until 30 days after that.
     */
    public function testAnIncreaseAppliesThirtyDaysAfterTheNoticeAtTheEarliest(): void
    {
        $subscription = $this->paidMonthly('account-1', '2026-01-15');

        self::assertSame(1, $this->increases->announce('basic', $this->cad(700), $this->at('2026-03-01'), $this->at('2026-01-20')));
        self::assertSame(700, $this->offer('basic')->price->minorUnits, 'new subscribers pay the new price at once');
        self::assertSame([$subscription], $this->increases->awaitingNotice());
        self::assertSame(500, $subscription->keptPrice()?->minorUnits);
        self::assertSame('2026-03-01', $subscription->priceIncreaseAt()?->format('Y-m-d'));
        self::assertTrue($subscription->awaitsPriceNotice());
        self::assertFalse($subscription->keepsPriceForGood());

        $notice = $this->increases->noticeFor($subscription, $this->at('2026-02-10'));
        self::assertSame($subscription->id, $notice->subscription);
        self::assertSame('account-1', $notice->subscriber);
        self::assertNull($notice->payer);
        self::assertSame('basic', $notice->offerCode);
        self::assertSame(500, $notice->currentPrice->minorUnits);
        self::assertSame(700, $notice->newPrice->minorUnits);
        self::assertSame('2026-03-12', $notice->risesAt->format('Y-m-d'));
        self::assertSame('2026-04-11', $notice->refuseBy->format('Y-m-d'));

        $this->increases->noticeSent($subscription, $this->at('2026-02-10'));

        self::assertSame([], $this->increases->awaitingNotice());
        self::assertFalse($subscription->awaitsPriceNotice());
        self::assertSame('2026-02-10', $subscription->priceNoticeAt()?->format('Y-m-d'));
        self::assertSame('2026-03-12', $subscription->priceRisesAt()?->format('Y-m-d'));
        self::assertSame(500, $this->renew($subscription, 'O-2', '2026-02-15'), 'the increase does not apply yet');
        self::assertSame(700, $this->renew($subscription, 'O-3', '2026-03-15'));
        self::assertNull($subscription->keptPrice());
        self::assertSame('2026-03-12', $subscription->priceRisesAt()->format('Y-m-d'), 'kept for the time the increase may be refused');

        self::assertFalse($subscription->mayRefusePriceIncrease($this->at('2026-04-11')->modify('+1 second'), 30));
        $this->increases->refuse($subscription, $this->at('2026-04-11'));

        self::assertTrue($subscription->cancelsAtPeriodEnd());
        self::assertSame(SubscriptionState::Active, $subscription->state());
    }

    /**
     * Told early, the subscriber pays the new price from the announced moment, not before.
     */
    public function testAnEarlyNoticeAppliesTheIncreaseOnTheAnnouncedDay(): void
    {
        $subscription = $this->paidMonthly('account-1', '2026-01-15');
        $this->increases->announce('basic', $this->cad(700), $this->at('2026-03-15'), $this->at('2026-01-20'));

        self::assertSame('2026-03-15', $this->increases->noticeFor($subscription, $this->at('2026-01-20'))->risesAt->format('Y-m-d'));
        $this->increases->noticeSent($subscription, $this->at('2026-01-20'));

        self::assertSame('2026-03-15', $subscription->priceRisesAt()?->format('Y-m-d'));
        self::assertSame(500, $this->renew($subscription, 'O-2', '2026-02-15'));
        self::assertSame(700, $this->renew($subscription, 'O-3', '2026-03-15'));
    }

    /**
     * Never told, the subscriber keeps the old price whatever the announced day.
     */
    public function testWithoutANoticeTheIncreaseNeverApplies(): void
    {
        $subscription = $this->paidMonthly('account-1', '2026-01-15');
        $this->increases->announce('basic', $this->cad(700), $this->at('2026-02-20'), $this->at('2026-01-20'));

        self::assertSame(500, $this->renew($subscription, 'O-2', '2026-02-15'));
        self::assertSame(500, $this->renew($subscription, 'O-3', '2026-03-15'));
        self::assertTrue($subscription->awaitsPriceNotice());
        self::assertFalse($subscription->mayRefusePriceIncrease($this->at('2026-03-15'), 30));
    }

    public function testCurrentSubscribersMayBeSparedForGood(): void
    {
        $subscription = $this->paidMonthly('account-1', '2026-01-15');

        $this->increases->spareCurrentSubscribers('basic', $this->cad(700));

        self::assertSame(700, $this->offer('basic')->price->minorUnits);
        self::assertTrue($subscription->keepsPriceForGood());
        self::assertNull($subscription->priceIncreaseAt());
        self::assertFalse($subscription->awaitsPriceNotice());
        self::assertSame([], $this->increases->awaitingNotice());

        // A later increase leaves what was promised alone.
        self::assertSame(0, $this->increases->announce('basic', $this->cad(900), $this->at('2026-03-01'), $this->at('2026-01-20')));
        self::assertTrue($subscription->keepsPriceForGood());
        self::assertSame(500, $this->renew($subscription, 'O-2', '2026-02-15'));
        self::assertSame(500, $this->renew($subscription, 'O-9', '2027-01-15'));

        try {
            $this->increases->noticeFor($subscription, $this->at('2026-01-20'));
            self::fail('A notice was drawn up.');
        } catch (SubscriptionRefused $subscriptionRefused) {
            self::assertStringContainsString('is owed no notice of a price increase', $subscriptionRefused->getMessage());
        }
    }

    /**
     * A second increase before the first applies keeps the oldest price, owes a new notice, and leaves the first one
     * refusable until its own time runs out.
     */
    public function testASecondIncreaseKeepsTheOldestPriceAndOwesANewNotice(): void
    {
        $subscription = $this->paidMonthly('account-1', '2026-01-15');
        $this->increases->announce('basic', $this->cad(700), $this->at('2026-03-01'), $this->at('2026-01-20'));
        $this->increases->noticeSent($subscription, $this->at('2026-01-25'));

        self::assertSame(1, $this->increases->announce('basic', $this->cad(900), $this->at('2026-04-01'), $this->at('2026-02-01')));

        self::assertSame(500, $subscription->keptPrice()?->minorUnits);
        self::assertTrue($subscription->awaitsPriceNotice());
        self::assertSame('2026-04-01', $subscription->priceIncreaseAt()?->format('Y-m-d'));
        self::assertTrue($subscription->mayRefusePriceIncrease($this->at('2026-03-31'), 30), 'the first increase may still be refused');
        self::assertSame(500, $this->renew($subscription, 'O-2', '2026-03-15'), 'a notice is owed again');

        $this->increases->noticeSent($subscription, $this->at('2026-02-01'));

        self::assertSame('2026-04-01', $subscription->priceRisesAt()?->format('Y-m-d'));
        self::assertSame(900, $this->renew($subscription, 'O-3', '2026-04-15'));
    }

    /**
     * A lower price set since is paid rather than the price kept.
     */
    public function testALowerPriceSinceIsPaidRatherThanThePriceKept(): void
    {
        $subscription = $this->paidMonthly('account-1', '2026-01-15');
        $this->increases->announce('basic', $this->cad(700), $this->at('2026-03-01'), $this->at('2026-01-20'));
        $this->offer('basic')->reprice($this->cad(400));

        self::assertSame(400, $this->renew($subscription, 'O-2', '2026-02-15'));
        self::assertSame(500, $subscription->keptPrice()?->minorUnits);
    }

    /**
     * The price is kept at one tier: a change to another tier drops it, at the next renewal or at once during a trial.
     */
    public function testAChangeOfTierDropsThePriceKept(): void
    {
        $subscription = $this->paidMonthly('account-1', '2026-01-15');
        $this->increases->announce('basic', $this->cad(700), $this->at('2026-03-01'), $this->at('2026-01-20'));
        $this->subscriptions->changeTo($subscription, 'pro');

        self::assertSame(999, $this->renew($subscription, 'O-2', '2026-02-15'));
        self::assertNull($subscription->keptPrice());
        self::assertFalse($subscription->awaitsPriceNotice());
        self::assertNull($subscription->priceRisesAt());

        $trial = $this->subscriptions->subscribe('account-2', 'pro', $this->at('2026-01-01'));
        $this->increases->announce('pro', $this->cad(1_299), $this->at('2026-03-01'), $this->at('2026-01-02'));
        self::assertSame(999, $trial->keptPrice()?->minorUnits);
        $this->subscriptions->changeNow($trial, 'team', 'O-4', null, $this->at('2026-01-03'));

        self::assertNull($trial->keptPrice());
        self::assertFalse($trial->awaitsPriceNotice());

        $leaving = $this->paidMonthly('account-3', '2026-01-15');
        $this->increases->announce('basic', $this->cad(800), $this->at('2026-03-01'), $this->at('2026-01-20'));
        $this->subscriptions->changeTo($leaving, 'free');
        $this->subscriptions->sweep($this->at('2026-02-15'));

        self::assertSame('free', $leaving->offerCode());
        self::assertNull($leaving->keptPrice(), 'a free renewal drops it too');
    }

    /**
     * A subscription changing to the raised tier at its next renewal keeps the price of that tier; one leaving it, or
     * ended, is not concerned.
     */
    public function testOnlyTheSubscriptionsRenewingAtTheOfferAreConcerned(): void
    {
        $joining = $this->paidMonthly('account-1', '2026-01-15', 'free');
        $this->subscriptions->changeTo($joining, 'basic');
        $leaving = $this->paidMonthly('account-2', '2026-01-15');
        $this->subscriptions->changeTo($leaving, 'free');
        $ended = $this->paidMonthly('account-3', '2026-01-15');
        $ended->cancel($this->at('2026-01-16'));
        $ended->expire($this->at('2026-02-15'));

        self::assertSame(1, $this->increases->announce('basic', $this->cad(700), $this->at('2026-03-01'), $this->at('2026-01-20')));

        self::assertSame(500, $joining->keptPrice()?->minorUnits);
        self::assertNull($leaving->keptPrice());
        self::assertNull($ended->keptPrice());
        self::assertFalse($ended->keepPrice($this->offer('basic'), null));
        self::assertSame([$joining], $this->increases->awaitingNotice(1));
    }

    #[TestWith(['2026-02-18 23:59:59'])]
    #[TestWith(['2026-04-20 00:00:01'])]
    public function testTheIncreaseIsAnnouncedThirtyToNinetyDaysAhead(string $effectiveAt): void
    {
        $subscription = $this->paidMonthly('account-1', '2026-01-15');

        try {
            $this->increases->announce('basic', $this->cad(700), new DateTimeImmutable($effectiveAt.' UTC'), $this->at('2026-01-20'));
            self::fail('The increase was announced.');
        } catch (InvalidValue $invalidValue) {
            self::assertSame('A price increase takes effect 30 to 90 days after it is announced.', $invalidValue->getMessage());
        }

        self::assertSame(500, $this->offer('basic')->price->minorUnits);
        self::assertNull($subscription->keptPrice());
    }

    public function testTheBoundsOfTheNoticeAreAccepted(): void
    {
        self::assertSame(0, $this->increases->announce('basic', $this->cad(600), $this->at('2026-02-19'), $this->at('2026-01-20')));
        self::assertSame(0, $this->increases->announce('basic', $this->cad(700), $this->at('2026-04-20'), $this->at('2026-01-20')));
        self::assertSame(700, $this->offer('basic')->price->minorUnits);
    }

    #[TestWith([500, 'CAD'])]
    #[TestWith([400, 'CAD'])]
    #[TestWith([700, 'USD'])]
    public function testOnlyAHigherPriceInTheOffersCurrencyIsAnIncrease(int $minorUnits, string $currency): void
    {
        $subscription = $this->paidMonthly('account-1', '2026-01-15');

        foreach ([fn (): int => $this->increases->announce('basic', Money::of($minorUnits, Currency::of($currency)), $this->at('2026-03-01'), $this->at('2026-01-20')), fn () => $this->increases->spareCurrentSubscribers('basic', Money::of($minorUnits, Currency::of($currency)))] as $raise) {
            try {
                $raise();
                self::fail('The increase was accepted.');
            } catch (InvalidValue $invalidValue) {
                self::assertSame('A price increase of the offer "basic" is a higher price in CAD; a lower one is set with Offer::reprice().', $invalidValue->getMessage());
            }
        }

        self::assertNull($subscription->keptPrice());
    }

    public function testAnUnknownOfferIsRefused(): void
    {
        $this->expectException(SubscriptionRefused::class);
        $this->expectExceptionMessageIsOrContains('No offer is known as "gold".');

        $this->increases->spareCurrentSubscribers('gold', $this->cad(700));
    }

    public function testANoticeIsSentOnceAndOnlyWhenOwed(): void
    {
        $subscription = $this->paidMonthly('account-1', '2026-01-15');

        foreach ([fn () => $this->increases->noticeSent($subscription, $this->at('2026-01-20')), fn (): PriceNotice => $this->increases->noticeFor($subscription, $this->at('2026-01-20'))] as $notice) {
            try {
                $notice();
                self::fail('A notice was owed.');
            } catch (SubscriptionRefused $subscriptionRefused) {
                self::assertSame(\sprintf('The subscription %s is owed no notice of a price increase.', $subscription->id), $subscriptionRefused->getMessage());
            }
        }

        $this->increases->announce('basic', $this->cad(700), $this->at('2026-03-01'), $this->at('2026-01-20'));
        $this->increases->noticeSent($subscription, $this->at('2026-01-21'));

        $this->expectException(SubscriptionRefused::class);

        $this->increases->noticeSent($subscription, $this->at('2026-01-22'));
    }

    /**
     * Once ended, a subscription is owed no notice and may refuse nothing.
     */
    public function testAnEndedSubscriptionIsOwedNoNotice(): void
    {
        $subscription = $this->paidMonthly('account-1', '2026-01-15');
        $this->increases->announce('basic', $this->cad(700), $this->at('2026-03-01'), $this->at('2026-01-20'));
        $this->increases->noticeSent($subscription, $this->at('2026-01-21'));

        $other = $this->paidMonthly('account-2', '2026-01-15');
        $this->increases->announce('basic', $this->cad(900), $this->at('2026-03-01'), $this->at('2026-01-20'));

        $subscription->cancel($this->at('2026-01-22'));
        $subscription->expire($this->at('2026-02-15'));

        self::assertFalse($subscription->awaitsPriceNotice());
        self::assertFalse($subscription->mayRefusePriceIncrease($this->at('2026-02-16'), 30));
        self::assertSame([$other], $this->increases->awaitingNotice());
        self::assertSame(500, $subscription->keptPrice()?->minorUnits, 'still kept, though ended');

        try {
            $this->increases->noticeFor($subscription, $this->at('2026-02-16'));
            self::fail('A notice was owed.');
        } catch (SubscriptionRefused $subscriptionRefused) {
            self::assertSame(\sprintf('The subscription %s is owed no notice of a price increase.', $subscription->id), $subscriptionRefused->getMessage());
        }

        try {
            $this->increases->refuse($subscription, $this->at('2026-02-16'));
            self::fail('The increase was refused.');
        } catch (SubscriptionRefused $subscriptionRefused) {
            self::assertSame(\sprintf('The subscription %s has no price increase it may still refuse.', $subscription->id), $subscriptionRefused->getMessage());
        }
    }

    /**
     * Refusing changes the subscriber's subscription: their features are read again.
     */
    public function testARefusalForgetsTheFeaturesRead(): void
    {
        $access = new FeatureAccess($this->repository, $this->offers);
        $increases = new PriceIncreases($this->offers, $this->repository, 30, 90, 30, $access);
        $subscription = $this->paidMonthly('account-1', '2026-01-15');
        $increases->announce('basic', $this->cad(700), $this->at('2026-03-01'), $this->at('2026-01-20'));
        $increases->noticeSent($subscription, $this->at('2026-01-20'));

        $access->features('account-1');
        $reads = $this->repository->reads['account-1'];

        $increases->refuse($subscription, $this->at('2026-01-21'));
        $access->features('account-1');

        self::assertSame($reads + 1, $this->repository->reads['account-1']);
    }

    /**
     * A notice and its refusal may be configured shorter or longer, never in a contradictory order.
     */
    public function testTheNoticeIsConfigured(): void
    {
        $increases = new PriceIncreases($this->offers, $this->repository, 0, 0, 0);
        $subscription = $this->paidMonthly('account-1', '2026-01-15');

        self::assertSame(1, $increases->announce('basic', $this->cad(700), $this->at('2026-01-20'), $this->at('2026-01-20')));
        $notice = $increases->noticeFor($subscription, $this->at('2026-01-21'));
        self::assertSame('2026-01-21', $notice->risesAt->format('Y-m-d'));
        self::assertSame('2026-01-21', $notice->refuseBy->format('Y-m-d'));

        foreach ([[-1, 90, 30], [31, 30, 30], [30, 90, -1]] as [$minimum, $maximum, $refusal]) {
            try {
                new PriceIncreases($this->offers, $this->repository, $minimum, $maximum, $refusal);
                self::fail('The notice was accepted.');
            } catch (InvalidValue $invalidValue) {
                self::assertSame('A price notice comes 0 days or more before the increase, at most as many days as its maximum, and its refusal lasts 0 days or more.', $invalidValue->getMessage());
            }
        }
    }

    /**
     * A subscription to `basic`, or to another monthly offer without trial, paid from that day.
     */
    private function paidMonthly(string $subscriber, string $at, string $offer = 'basic'): Subscription
    {
        $subscription = $this->subscriptions->subscribe($subscriber, $offer, $this->at($at));

        if (SubscriptionState::Pending === $subscription->state()) {
            $this->subscriptions->order($subscription, 'O-'.$subscriber, null, $this->at($at));
            $this->subscriptions->paid($subscription, 'O-'.$subscriber, $this->at($at));
        }

        return $subscription;
    }

    /**
     * Orders and pays the next period, of a paid tier, on that day; what the order cost.
     */
    private function renew(Subscription $subscription, string $orderNumber, string $at): int
    {
        $order = $this->subscriptions->order($subscription, $orderNumber, null, $this->at($at));
        $this->subscriptions->paid($subscription, $orderNumber, $this->at($at));

        return $order->total()->minorUnits;
    }

    private function offer(string $code): Offer
    {
        return $this->offers->find($code) ?? self::fail();
    }

    private function monthly(string $code, int $rank, int $price): Offer
    {
        return Offer::create($code, 'studio', $rank, ucfirst($code), $this->cad($price), BillingPeriod::of(BillingUnit::Month), 0, 'digital', ['projects:3']);
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }

    private function at(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date.' 00:00 UTC');
    }
}
