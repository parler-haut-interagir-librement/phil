<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Infrastructure\Subscription;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceSubscriptionBundle\Application\OfferSellables;
use Phil\CommerceSubscriptionBundle\Application\Subscriptions;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionEnded;
use Phil\CommerceSubscriptionBundle\Domain\Model\Offer;
use Phil\CommerceSubscriptionBundle\Domain\Model\Subscription;
use Phil\CommerceSubscriptionBundle\Domain\Offer\BillingUnit;
use Phil\CommerceSubscriptionBundle\Domain\Subscription\SubscriptionEnding;
use Phil\CommerceSubscriptionBundle\Domain\Subscription\SubscriptionState;
use Phil\CommerceSubscriptionBundle\Domain\ValueObject\BillingPeriod;
use Phil\CommerceSubscriptionBundle\Domain\ValueObject\StableIdentifier;
use Phil\DonationsBundle\Application\Pledges;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Domain\Donation\PledgeStatus;
use Phil\DonationsBundle\Domain\Event\DonationReceived;
use Phil\DonationsBundle\Infrastructure\Commerce\DonationPurchases;
use Phil\DonationsBundle\Infrastructure\Commerce\PledgeCharge;
use Phil\DonationsBundle\Infrastructure\InMemory\InMemoryDonations;
use Phil\DonationsBundle\Infrastructure\Subscription\SubscriptionBilling;
use Phil\DonationsBundle\Infrastructure\Subscription\SubscriptionCharges;
use Phil\DonationsBundle\Infrastructure\Subscription\SubscriptionEndings;
use Phil\DonationsBundle\Tests\Unit\Fixture\Gifts;
use Phil\DonationsBundle\Tests\Unit\Fixture\InMemoryOffers;
use Phil\DonationsBundle\Tests\Unit\Fixture\InMemorySubscriptions;
use Phil\DonationsBundle\Tests\Unit\Infrastructure\CommerceFixture;
use Phil\DonationsBundle\Tests\Unit\Infrastructure\RecordingDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SubscriptionBilling::class)]
#[CoversClass(SubscriptionCharges::class)]
#[CoversClass(SubscriptionEndings::class)]
#[CoversClass(PledgeCharge::class)]
#[CoversClass(Pledges::class)]
#[CoversClass(DonationPurchases::class)]
final class SubscriptionBillingTest extends TestCase
{
    private const string START = '2026-01-31T10:00:00Z';

    private CommerceFixture $commerce;

    private InMemoryOffers $offers;

    private InMemorySubscriptions $subscriptions;

    private InMemoryDonations $donations;

    private RecordingDispatcher $events;

    private Subscriptions $service;

    #[Override]
    protected function setUp(): void
    {
        $this->commerce = new CommerceFixture();
        $this->offers = new InMemoryOffers();
        $this->subscriptions = new InMemorySubscriptions();
        $this->donations = new InMemoryDonations();
        $this->events = new RecordingDispatcher();
        $this->service = new Subscriptions($this->offers, $this->subscriptions, new OrderModifier([new OfferSellables($this->offers, $this->subscriptions)], [], []), 1, dispatcher: $this->events);
    }

    public function testTheFirstMonthOpensASubscriptionAlreadyPaid(): void
    {
        $pledge = $this->open();
        $subscription = $this->subscriptionOf($pledge);

        self::assertSame([SubscriptionState::Active, 'customer-1', 'customer-1', false], [$subscription->state(), $subscription->subscriber, $subscription->payer(), $subscription->cancelsAtPeriodEnd()]);
        self::assertEquals($pledge->nextDueAt(), $subscription->periodEnd());
        self::assertFalse($pledge->isDueAt(new DateTimeImmutable('2027-01-01')), 'The application charges nothing itself.');

        $offer = $this->offers->find('donation-'.$pledge->id);
        self::assertSame(['Monthly donation to General fund', 1_500, 'donation', 'donation-'.$pledge->id, 0, 0, false], [$offer?->name(), $offer?->price->minorUnits, $offer?->taxCategory, $offer?->family, $offer?->rank, $offer?->trialDays, $offer?->isActive()]);
        self::assertCount(1, $this->events->dispatched, 'The donation is told of, never a subscription started.');
        self::assertInstanceOf(DonationReceived::class, $this->events->dispatched[0]);
    }

    public function testTheNextMonthIsOneGiftOfThePledge(): void
    {
        $pledge = $this->open();
        $order = $this->renew($pledge, 'B-1', '2026-02-28T10:00:00Z');
        $recorded = $this->purchases()($this->paid($order, '2026-02-28T10:00:00Z'));

        self::assertCount(1, $recorded);
        self::assertSame(['B-1#1', 'general', 1_500, 'customer-1', $pledge->id], [$recorded[0]->id, $recorded[0]->fund, $recorded[0]->amount->minorUnits, $recorded[0]->customer, $recorded[0]->pledge]);
        self::assertSame([], $this->purchases()($this->paid($order, '2026-02-28T10:00:00Z')));
        $charged = $this->pledge($pledge->id);
        self::assertSame([2, '2026-03-31'], [$charged->charges(), $charged->nextDueAt()->format('Y-m-d')]);
        self::assertEquals($charged->nextDueAt(), $this->subscriptionOf($charged)->periodEnd());
    }

    public function testLinesOfSomethingElseAreNoGift(): void
    {
        $this->offers->add(Offer::create('pro', 'studio', 0, 'Pro', Gifts::money(1_000), BillingPeriod::of(BillingUnit::Month), 0, 'digital'));
        $subscription = $this->service->subscribe('customer-1', 'pro', new DateTimeImmutable(self::START));
        $order = $this->service->order($subscription, 'C-1', null, new DateTimeImmutable(self::START));
        $this->commerce->add($order);

        self::assertSame([], $this->purchases()($this->paid($order, self::START)));

        $gone = $this->open('A-2');
        $order = $this->renew($gone, 'C-2', '2026-02-28T10:00:00Z');
        $this->subscriptions->subscriptions = [];
        self::assertSame([], $this->purchases()($this->paid($order, self::START)));
    }

    public function testWhichOfferIsAPledges(): void
    {
        $id = Pledge::idFor('A-1', 'general');

        self::assertSame($id, SubscriptionBilling::pledgeOf('donation-'.$id));
        self::assertNull(SubscriptionBilling::pledgeOf($id));
        self::assertNull(SubscriptionBilling::pledgeOf('donation-gold'));
        self::assertNull(SubscriptionBilling::pledgeOf('pro'));
    }

    public function testAGuestAndAnEmailAddressStayWithTheApplication(): void
    {
        self::assertNull($this->billing()->open(Gifts::pledge(customer: null)));
        self::assertNull($this->billing()->open(Gifts::pledge(customer: 'ada@example.org')));
        self::assertSame([], $this->offers->offers);
    }

    public function testPausedAndResumedWithinTheMonthPaid(): void
    {
        $pledge = $this->open();
        $subscription = $this->subscriptionOf($pledge);
        $pledges = new Pledges($this->commerce->pledges, $this->billing());

        self::assertSame(PledgeStatus::Paused, $pledges->pause($pledge->id, new DateTimeImmutable('2026-02-05'))->status());
        self::assertTrue($subscription->cancelsAtPeriodEnd());

        self::assertSame($subscription->id, $pledges->resume($pledge->id, new DateTimeImmutable('2026-02-10'))->subscription());
        self::assertFalse($subscription->cancelsAtPeriodEnd());
        self::assertCount(1, $this->subscriptions->subscriptions);
    }

    /**
     * Started on 30 January at 23:00 in Toronto, 31 January in UTC, where the subscription counts once stored.
     */
    public function testResumedInTheMonthPaidWhateverTheTimeZone(): void
    {
        $pledge = Gifts::pledge(at: '2026-01-30T23:00:00 America/Toronto');
        $pledge->billThrough($this->billing()->open($pledge));

        $stored = Subscription::fromGift($this->offers->find('donation-'.$pledge->id) ?? self::fail(), StableIdentifier::of('customer-1', 'donor'), 'customer-1', 1, Gifts::money(2_500), new DateTimeImmutable('2026-01-31T04:00:00Z'));
        $this->subscriptions->add($stored);
        $pledge->billThrough($stored->id);
        $this->commerce->pledges->add($pledge);

        self::assertSame([90_000, false], [$pledge->nextDueAt()->getTimestamp() - ($stored->periodEnd()?->getTimestamp() ?? 0) + 3_600, $stored->cancelsAtPeriodEnd()]);

        $pledges = new Pledges($this->commerce->pledges, $this->billing());
        $pledges->pause($pledge->id, new DateTimeImmutable('2026-02-05'));

        self::assertSame($stored->id, $pledges->resume($pledge->id, new DateTimeImmutable('2026-02-10'))->subscription());
    }

    /**
     * The pledge is due on 15 February at 10:00: a subscription that ends two days away is of another month.
     */
    #[DataProvider('periods')]
    public function testResumedTakesTheSubscriptionOfTheSameMonthOnly(string $startedAt, bool $same): void
    {
        $pledge = Gifts::pledge(at: '2026-01-15T10:00:00Z');
        $this->billing()->open($pledge);
        $stored = Subscription::fromGift($this->offers->find('donation-'.$pledge->id) ?? self::fail(), StableIdentifier::of('customer-1', 'donor'), 'customer-1', 1, Gifts::money(2_500), new DateTimeImmutable($startedAt));
        $this->subscriptions->add($stored);
        $pledge->billThrough($stored->id);
        $this->billing()->close($pledge, new DateTimeImmutable('2026-01-20'));

        self::assertSame($same, $stored->id === $this->billing()->open($pledge));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function periods(): iterable
    {
        yield 'two days before' => ['2026-01-13T10:00:00Z', false];
        yield 'less than two days before' => ['2026-01-13T10:00:01Z', true];
        yield 'less than two days after' => ['2026-01-17T09:59:59Z', true];
        yield 'two days after' => ['2026-01-17T10:00:00Z', false];
    }

    public function testResumedAfterTheMonthPaidOpensAnother(): void
    {
        $pledge = $this->open();
        $first = $this->subscriptionOf($pledge);
        $pledges = new Pledges($this->commerce->pledges, $this->billing());
        $pledges->pause($pledge->id, new DateTimeImmutable('2026-02-05'));
        $this->sweep('2026-02-28T10:00:00Z');
        self::assertSame(SubscriptionState::Ended, $first->state());
        self::assertSame(PledgeStatus::Paused, $this->pledge($pledge->id)->status(), 'The end asked for does not cancel the pledge.');

        $resumed = $pledges->resume($pledge->id, new DateTimeImmutable('2026-04-10T00:00:00Z'));
        $second = $this->subscriptionOf($resumed);

        self::assertNotSame($first->id, $second->id);
        self::assertSame('2026-04-30T10:00:00+00:00', $second->periodEnd()?->format(\DATE_ATOM));
        self::assertCount(1, $this->offers->offers, 'The same offer serves again.');
        self::assertSame([], $this->subscriptions->periodOverBy(new DateTimeImmutable('2026-04-30T09:59:59Z')), 'No month missed is caught up.');
    }

    public function testResumedLateWhileTheOldSubscriptionStillEnds(): void
    {
        $pledge = $this->open();
        $first = $this->subscriptionOf($pledge);
        $pledges = new Pledges($this->commerce->pledges, $this->billing());
        $pledges->pause($pledge->id, new DateTimeImmutable('2026-02-05'));

        // The sweep has not run: the subscription is still there, its period over.
        $resumed = $pledges->resume($pledge->id, new DateTimeImmutable('2026-04-10T00:00:00Z'));

        self::assertNotSame($first->id, $resumed->subscription());
        self::assertTrue($first->cancelsAtPeriodEnd());
    }

    public function testCancelledEndsAtTheMonthPaidWithoutAnotherCharge(): void
    {
        $pledge = $this->open();
        $subscription = $this->subscriptionOf($pledge);
        $pledges = new Pledges($this->commerce->pledges, $this->billing());
        $pledges->cancel($pledge->id, new DateTimeImmutable('2026-02-05'));

        self::assertSame([], $this->sweep('2026-02-28T10:00:00Z'));
        self::assertSame(SubscriptionState::Ended, $subscription->state());
        self::assertEquals(new DateTimeImmutable('2026-02-05'), $this->pledge($pledge->id)->cancelledAt());
        $this->billing()->close($pledge, new DateTimeImmutable('2026-03-06'));
        $this->billing()->close(Gifts::pledge(), new DateTimeImmutable('2026-03-06'));
    }

    public function testRefusedPaymentsPauseThePledge(): void
    {
        $pledge = $this->open();
        $this->renew($pledge, 'B-1', '2026-02-28T10:00:00Z', paid: false);
        $this->service->paymentFailed($this->subscriptionOf($pledge), 'B-1', new DateTimeImmutable('2026-02-28T11:00:00Z'));
        $this->tellEndings();

        self::assertSame(PledgeStatus::Paused, $this->pledge($pledge->id)->status());
    }

    public function testCancelledFromTheSubscriptionsCancelsThePledge(): void
    {
        $pledge = $this->open();
        $this->service->cancel($this->subscriptionOf($pledge), new DateTimeImmutable('2026-02-05'));
        $this->sweep('2026-02-28T10:00:00Z');

        self::assertSame(PledgeStatus::Cancelled, $this->pledge($pledge->id)->status());
        self::assertEquals(new DateTimeImmutable('2026-02-28T10:00:00Z'), $this->pledge($pledge->id)->cancelledAt());
    }

    public function testTheEndOfAnotherSubscriptionLeavesThePledge(): void
    {
        $pledge = $this->open();
        $ended = static fn (string $subscription, string $offer): SubscriptionEnded => new SubscriptionEnded($subscription, 'customer-1', $offer, SubscriptionEnding::Cancelled, new DateTimeImmutable('2026-02-28'));
        $endings = new SubscriptionEndings($this->commerce->pledges);
        $endings($ended('another', 'donation-'.$pledge->id));
        $endings($ended((string) $pledge->subscription(), 'pro'));
        $endings($ended((string) $pledge->subscription(), 'donation-'.Pledge::idFor('Z-9', 'general')));

        self::assertSame(PledgeStatus::Active, $this->pledge($pledge->id)->status());
    }

    public function testNoNewPledgeWhenTheyStayWithTheApplication(): void
    {
        $opened = $this->open();
        $billing = $this->billing(false);

        self::assertNull($billing->open(Gifts::pledge('A-9')));
        self::assertSame($opened->subscription(), $billing->open($opened), 'Those billed already stay so.');
    }

    public function testASubscriptionNeverCommittedIsOpenedAgain(): void
    {
        $pledge = $this->open();
        $lost = $pledge->subscription();
        $this->subscriptions->subscriptions = [];
        $this->offers->offers = [];

        self::assertSame([], $this->purchases()($this->paid($this->commerce->find('A-1') ?? self::fail(), self::START)));

        $reopened = $this->pledge($pledge->id);
        self::assertNotSame($lost, $reopened->subscription());
        self::assertEquals($reopened->nextDueAt(), $this->subscriptionOf($reopened)->periodEnd());

        $kept = $reopened->subscription();
        $this->purchases()($this->paid($this->commerce->find('A-1') ?? self::fail(), self::START));
        self::assertSame($kept, $this->pledge($pledge->id)->subscription());
        self::assertSame($kept, $this->subscriptionOf($reopened)->id);
    }

    public function testAPledgePausedOrChargedSinceIsNotOpenedAgain(): void
    {
        foreach (['paused' => static fn (Pledge $pledge) => $pledge->pause(), 'charged' => static fn (Pledge $pledge) => $pledge->recordCharge(new DateTimeImmutable('2026-02-28')), 'left' => static fn (Pledge $pledge) => $pledge->billThrough(null)] as $number => $change) {
            $pledge = $this->open($number);
            $change($pledge);
            $this->commerce->pledges->add($pledge);
            $billed = $pledge->subscription();
            $this->subscriptions->subscriptions = [];
            $order = $this->commerce->find($number) ?? self::fail();
            $this->purchases()($this->paid($order, self::START));

            self::assertSame([$billed, []], [$this->pledge($pledge->id)->subscription(), $this->subscriptions->subscriptions], $number);
        }
    }

    public function testTheOfferOfAPledgeTheApplicationChargedTakesTheTitleOfTheFund(): void
    {
        $pledge = Gifts::pledge(at: '2026-01-31T10:00:00Z');
        $this->billing()->open($pledge);
        self::assertSame('General fund', $this->offers->find('donation-'.$pledge->id)?->name());

        $gone = Gifts::pledge('A-2', fund: 'closed');
        $this->billing()->open($gone);
        self::assertSame('closed', $this->offers->find('donation-'.$gone->id)?->name());

        $long = Gifts::pledge('A-3');
        $this->billing()->open($long, str_repeat('é', 256));
        self::assertSame(str_repeat('é', 255), $this->offers->find('donation-'.$long->id)?->name());
    }

    /**
     * The line of the one-time gift comes first: it names no offer.
     */
    public function testTheOfferOpenedAgainIsNamedByTheMonthlyLine(): void
    {
        $order = $this->commerce->order('A-1', ['donation:general:one_time' => ['amount' => '2500'], 'donation:general:monthly' => ['amount' => '1500']], 'customer-1');
        $this->purchases()($this->paid($order, self::START));
        $this->subscriptions->subscriptions = [];
        $this->offers->offers = [];
        $this->purchases()($this->paid($order, self::START));

        self::assertSame('Monthly donation to General fund', $this->offers->find('donation-'.Pledge::idFor('A-1', 'general'))?->name());
    }

    public function testAnOfferIsMadeOnce(): void
    {
        $this->billing()->open(Gifts::pledge());
        $offer = $this->offers->find('donation-'.Gifts::pledge()->id);
        $this->billing()->open(Gifts::pledge());

        self::assertSame($offer, $this->offers->find('donation-'.Gifts::pledge()->id));
    }

    public function testTwoMonthlyLinesOfOneFundOpenOnePledge(): void
    {
        $this->commerce->order('A-1', ['donation:general:monthly' => ['amount' => '1500']], 'customer-1');
        $order = $this->commerce->find('A-1') ?? self::fail();
        $other = $this->commerce->order('A-0', ['donation:general:monthly' => ['amount' => '2000']], 'customer-1')->lines()[0];
        $order->add(Sellable::of($other->reference->unconfigured(), $other->description, Gifts::money(0), 'donation')->withOptions($this->commerce->sellables->optionsOf($other->reference->unconfigured(), Gifts::money(0)->currency)), 1, Gifts::money(0), $other->configuration);

        self::assertCount(2, $this->purchases()($this->paid($order, self::START)));
        self::assertCount(1, $this->commerce->pledges->active('general'));
        self::assertCount(1, $this->subscriptions->subscriptions);
    }

    private function open(string $number = 'A-1'): Pledge
    {
        $order = $this->commerce->order($number, ['donation:general:monthly' => ['amount' => '1500']], 'customer-1');
        $this->purchases()($this->paid($order, self::START));

        return $this->pledge(Pledge::idFor($number, 'general'));
    }

    private function renew(Pledge $pledge, string $number, string $at, bool $paid = true): Order
    {
        $due = $this->service->sweep(new DateTimeImmutable($at));
        self::assertContains($this->subscriptionOf($pledge), $due);
        $order = $this->service->order($this->subscriptionOf($pledge), $number, null, new DateTimeImmutable($at));
        $this->commerce->add($order);

        if ($paid) {
            $this->service->paid($this->subscriptionOf($pledge), $number, new DateTimeImmutable($at));
        }

        return $order;
    }

    /**
     * @return list<Subscription>
     */
    private function sweep(string $at): array
    {
        $due = $this->service->sweep(new DateTimeImmutable($at));
        $this->tellEndings();

        return $due;
    }

    private function tellEndings(): void
    {
        foreach ($this->events->dispatched as $event) {
            if ($event instanceof SubscriptionEnded) {
                new SubscriptionEndings($this->commerce->pledges)($event);
            }
        }
    }

    private function purchases(): DonationPurchases
    {
        return new DonationPurchases($this->commerce, $this->donations, $this->commerce->pledges, $this->events, $this->billing(), new SubscriptionCharges($this->subscriptions, $this->commerce->pledges));
    }

    private function billing(bool $opens = true): SubscriptionBilling
    {
        return $opens
            ? new SubscriptionBilling($this->offers, $this->subscriptions, $this->service, $this->commerce->funds, 'donation')
            : new SubscriptionBilling($this->offers, $this->subscriptions, $this->service, $this->commerce->funds, 'donation', false);
    }

    private function pledge(string $id): Pledge
    {
        return $this->commerce->pledges->find($id) ?? self::fail('No such pledge.');
    }

    private function subscriptionOf(Pledge $pledge): Subscription
    {
        return $this->subscriptions->find((string) $pledge->subscription()) ?? self::fail('No subscription bills the pledge.');
    }

    private function paid(Order $order, string $at): OrderPurchased
    {
        return new OrderPurchased($order->number, $order->customer(), null, Gifts::money(0), new DateTimeImmutable($at));
    }
}
