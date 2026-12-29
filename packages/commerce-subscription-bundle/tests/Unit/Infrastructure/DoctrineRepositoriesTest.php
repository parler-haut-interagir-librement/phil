<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\CommerceSubscriptionBundle\Domain\Gift\GiftRenewal;
use Phil\CommerceSubscriptionBundle\Domain\Model\Gift;
use Phil\CommerceSubscriptionBundle\Domain\Model\Offer;
use Phil\CommerceSubscriptionBundle\Domain\Model\Seat;
use Phil\CommerceSubscriptionBundle\Domain\Model\Subscription;
use Phil\CommerceSubscriptionBundle\Domain\Offer\BillingUnit;
use Phil\CommerceSubscriptionBundle\Domain\ValueObject\BillingPeriod;
use Phil\CommerceSubscriptionBundle\Domain\ValueObject\StableIdentifier;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\DoctrineGiftRepository;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\DoctrineOfferRepository;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\DoctrinePriceIncreaseRepository;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\DoctrineSeatRepository;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\DoctrineSubscriptionRepository;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The Doctrine adapters on an in-memory SQLite database, each read from a fresh unit of work.
 */
#[CoversClass(DoctrineOfferRepository::class)]
#[CoversClass(DoctrineSubscriptionRepository::class)]
#[CoversClass(DoctrineGiftRepository::class)]
#[CoversClass(DoctrineSeatRepository::class)]
#[CoversClass(DoctrinePriceIncreaseRepository::class)]
final class DoctrineRepositoriesTest extends TestCase
{
    private EntityManager $entityManager;

    private DoctrineOfferRepository $offers;

    private DoctrineSubscriptionRepository $subscriptions;

    protected function setUp(): void
    {
        $config = new Configuration();
        $config->setMetadataDriverImpl(new AttributeDriver([\dirname(__DIR__, 3).'/src/Domain/Model']));
        $config->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config), $config);
        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
        $this->offers = new DoctrineOfferRepository($this->entityManager);
        $this->subscriptions = new DoctrineSubscriptionRepository($this->entityManager);
        $this->offers->add($this->offer('free', 0, 0, 0));
        $this->offers->add($this->offer('pro', 1, 1_000, 0));
        $this->offers->add($this->offer('trial', 2, 2_000, 14));

        $this->entityManager->flush();
    }

    public function testOffersAreFoundByCodeAndFamily(): void
    {
        $this->offers->add(Offer::create('other', 'elsewhere', 0, 'Other', Money::zero(Currency::of('CAD')), BillingPeriod::of(BillingUnit::Month), 0, 'digital'));
        // Ranked after the others although their codes come first: a family is listed by rank, then by code.
        $this->offers->add($this->offer('basic', 3, 500, 0));
        $this->offers->add($this->offer('annual', 3, 500, 0));

        $this->entityManager->flush();
        $this->entityManager->clear();

        self::assertSame('Pro', $this->offers->find('pro')?->name());
        self::assertNull($this->offers->find('gone'));
        self::assertSame(['free', 'pro', 'trial', 'annual', 'basic'], array_map(static fn (Offer $offer): string => $offer->code, $this->offers->family('plans')));
        self::assertSame([], $this->offers->findByCodes([]));
        self::assertSame(['free', 'pro'], array_keys($this->offers->findByCodes(['free', 'gone', 'pro'])));
        self::assertSame('Pro', $this->offers->findByCodes(['pro'])['pro']->name());
    }

    public function testSubscriptionsAreReadByEachQuery(): void
    {
        $pending = $this->subscribe('a', 'pro', '2026-01-01');
        $awaiting = $this->subscribe('b', 'pro', '2026-01-02');
        $awaiting->awaitPayment('O-1', $this->at('2026-01-02'));

        $later = $this->subscribe('a', 'pro', '2026-01-03');
        $free = $this->subscribe('c', 'free', '2026-01-01');
        $trial = $this->subscribe('d', 'trial', '2026-01-01');
        $this->entityManager->flush();
        $this->entityManager->clear();

        self::assertSame($pending->id, $this->subscriptions->find($pending->id)?->id);
        self::assertNull($this->subscriptions->find('gone'));
        self::assertSame([$pending->id, $later->id], $this->ids($this->subscriptions->forSubscriber('a')));
        self::assertSame([$pending->id, $free->id, $later->id], $this->ids($this->subscriptions->forSubscribers(['c', 'a'])));
        self::assertSame([], $this->subscriptions->forSubscribers([]));
        self::assertSame([$pending->id, $later->id], $this->ids($this->subscriptions->pendingWithoutOrder()));
        self::assertSame([$pending->id], $this->ids($this->subscriptions->pendingWithoutOrder(1)));
        self::assertSame([$pending->id, $awaiting->id], $this->ids($this->subscriptions->pendingCreatedBefore($this->at('2026-01-03'))));
        self::assertSame([$pending->id], $this->ids($this->subscriptions->pendingCreatedBefore($this->at('2026-01-03'), 1)));
        self::assertSame([$trial->id, $free->id], $this->ids($this->subscriptions->periodOverBy($this->at('2026-02-01'))));
        self::assertSame([$trial->id], $this->ids($this->subscriptions->periodOverBy($this->at('2026-02-01'), 1)));
        self::assertSame([], $this->subscriptions->periodOverBy($this->at('2026-01-14')));
        self::assertSame([$trial->id], $this->ids($this->subscriptions->periodOverBy($this->at('2026-01-15'))));
    }

    /**
     * The orders unpaid for too long, by the moment of the renewal, of the change of tier or of the first failure; a
     * local time is compared in UTC, as the columns are.
     */
    public function testTheUnpaidSubscriptionsAreRead(): void
    {
        $pro = $this->offers->find('pro') ?? self::fail();
        $month = $pro->period;
        $paid = function (string $subscriber) use ($month): Subscription {
            $subscription = $this->subscribe($subscriber, 'pro', '2026-01-01');
            $subscription->awaitPayment('O-'.$subscriber, $this->at('2026-01-01'));
            $subscription->paid('O-'.$subscriber, $month, $this->at('2026-01-01'));

            return $subscription;
        };

        $renewing = $paid('a');
        $renewing->awaitPayment('R-a', $this->at('2026-02-01'));

        $changing = $paid('b');
        $changing->startImmediateChange($this->offers->find('trial') ?? self::fail(), $this->at('2026-01-20'));
        $changing->awaitChangePayment('C-b', Money::of(2_000, Currency::of('CAD')), Money::zero(Currency::of('CAD')));

        $pastDue = $paid('c');
        $pastDue->awaitPayment('R-c', $this->at('2026-02-01'));
        $pastDue->paymentFailed('R-c', 3, $this->at('2026-02-03'));

        $undated = $paid('d');
        $undated->awaitPayment('R-d', $this->at('2026-02-01'));

        $undatedPastDue = $paid('e');
        $undatedPastDue->awaitPayment('R-e', $this->at('2026-02-01'));
        $undatedPastDue->paymentFailed('R-e', 3, $this->at('2026-02-03'));

        $trial = $this->subscribe('f', 'trial', '2026-01-01');
        $trial->awaitPayment('R-f', $this->at('2026-01-15'));
        $paid('g');
        $this->subscribe('h', 'pro', '2026-01-01')->awaitPayment('O-h', $this->at('2026-01-01'));

        $this->entityManager->flush();
        $this->entityManager->getConnection()->update('phil_commerce_subscription', ['unpaid_since' => null], ['id' => $undated->id]);
        $this->entityManager->getConnection()->update('phil_commerce_subscription', ['past_due_since' => null], ['id' => $undatedPastDue->id]);
        $this->entityManager->clear();

        $early = $this->at('2025-12-01');
        $read = fn (DateTimeImmutable $unpaid, DateTimeImmutable $pastDue, ?int $limit = null, ?string $after = null): array => $this->ids($this->subscriptions->unpaidSince($unpaid, $pastDue, $limit, $after));

        self::assertSame([$undated->id, $undatedPastDue->id], $read($early, $early));
        self::assertSame([$undated->id, $undatedPastDue->id, $trial->id], $read($this->at('2026-01-19'), $early));
        self::assertSame([$changing->id, $undated->id, $undatedPastDue->id, $trial->id], $read($this->at('2026-01-20'), $early));
        self::assertSame([$renewing->id, $changing->id, $undated->id, $undatedPastDue->id, $trial->id], $read($this->at('2026-02-01'), $this->at('2026-02-02')));
        self::assertSame([$pastDue->id, $undated->id, $undatedPastDue->id], $read($early, $this->at('2026-02-03')));

        $local = $this->at('2026-02-01')->setTimezone(new DateTimeZone('America/Toronto'));
        self::assertContains($renewing->id, $read($local, $early));
        self::assertContains($pastDue->id, $read($early, $this->at('2026-02-03')->setTimezone(new DateTimeZone('America/Toronto'))));

        self::assertSame([$undated->id], $read($early, $early, 1));
        self::assertSame([$undatedPastDue->id], $read($early, $early, 1, $undated->id));
    }

    /**
     * A subscriber's subscriptions come back by their start, then by identifier, whatever the order they were stored in.
     */
    public function testASubscribersSubscriptionsComeBackByStartThenIdentifier(): void
    {
        $pro = $this->offers->find('pro') ?? self::fail();
        $later = Subscription::start($pro, 'a', $this->at('2026-02-01'));
        $first = Subscription::start($pro, 'a', $this->at('2026-01-01'));
        $second = Subscription::start($this->offers->find('free') ?? self::fail(), 'a', $this->at('2026-01-01'));

        foreach ([$later, $second, $first] as $subscription) {
            $this->subscriptions->add($subscription);
            $this->entityManager->flush();
        }

        $this->entityManager->clear();

        self::assertSame([$first->id, $second->id, $later->id], $this->ids($this->subscriptions->forSubscriber('a')));
        self::assertSame([$first->id, $second->id, $later->id], $this->ids($this->subscriptions->forSubscribers(['a'])));
    }

    /**
     * The subscriptions renewing at an offer, by their current tier or the tier changed to, and those owed a notice;
     * the price kept and the notice come back as stored.
     */
    public function testTheSubscriptionsOfAPriceIncreaseAreRead(): void
    {
        $increases = new DoctrinePriceIncreaseRepository($this->entityManager);
        $pro = $this->offers->find('pro') ?? self::fail();
        $first = $this->subscribe('a', 'pro', '2026-01-01');
        $joining = $this->subscribe('b', 'free', '2026-01-02');
        $joining->changeTo($pro);

        $leaving = $this->subscribe('c', 'pro', '2026-01-03');
        $leaving->changeTo($this->offers->find('trial') ?? self::fail());

        $ended = $this->subscribe('d', 'pro', '2026-01-04');
        $ended->abandon($this->at('2026-01-05'));
        $this->subscribe('e', 'trial', '2026-01-05');
        $told = $this->subscribe('f', 'pro', '2026-01-06');
        $this->entityManager->flush();

        self::assertSame([$first->id, $joining->id, $leaving->id, $told->id], $this->ids($increases->renewingAt('pro')));
        self::assertSame([], $increases->awaitingPriceNotice());

        foreach ([$first, $joining, $told] as $subscription) {
            $subscription->keepPrice($pro, $this->at('2026-03-01'));
        }

        $told->priceNoticeSent($this->at('2026-01-10'), 30);
        $this->entityManager->flush();
        $this->entityManager->clear();

        self::assertSame([$first->id, $joining->id], $this->ids($increases->awaitingPriceNotice()));
        self::assertSame([$first->id], $this->ids($increases->awaitingPriceNotice(1)));

        $read = $this->subscriptions->find($told->id) ?? self::fail();
        self::assertSame(1_000, $read->keptPrice()?->minorUnits);
        self::assertSame('2026-03-01T00:00:00+00:00', $read->priceIncreaseAt()?->format(\DATE_ATOM));
        self::assertSame('2026-01-10T00:00:00+00:00', $read->priceNoticeAt()?->format(\DATE_ATOM));
        self::assertSame('2026-03-01T00:00:00+00:00', $read->priceRisesAt()?->format(\DATE_ATOM));
        self::assertFalse($read->awaitsPriceNotice());
        self::assertSame(1_000, $read->renewalPrice($this->offers->find('pro') ?? self::fail())->minorUnits);
    }

    public function testGiftsAreFoundByIdAndCode(): void
    {
        $gifts = new DoctrineGiftRepository($this->entityManager);
        $gift = Gift::buy($this->offers->find('pro') ?? self::fail(), StableIdentifier::of('buyer-1', 'buyer'), 1, GiftRenewal::BuyerPays, $this->at('2026-01-01'));
        $gift->awaitPayment('G-1', Money::of(1_000, Currency::of('CAD')));

        $code = $gift->paid('G-1', $this->at('2027-01-01'));
        $gifts->add($gift);
        $this->entityManager->flush();
        $this->entityManager->clear();

        self::assertSame($gift->id, $gifts->find($gift->id)?->id);
        self::assertNull($gifts->find('gone'));
        self::assertSame($gift->id, $gifts->findByCodeHash(Gift::hashOf($code) ?? 'none')?->id);
        self::assertNull($gifts->findByCodeHash(hash('sha256', 'nothing')));
    }

    public function testSeatsAreCountedInTheOrderTheyWereAssigned(): void
    {
        $seats = new DoctrineSeatRepository($this->entityManager);
        $guild = $this->subscribe('guild', 'free', '2026-01-01');
        $other = $this->subscribe('other', 'free', '2026-01-01');

        foreach ([['cat', '2026-01-03'], ['bob', '2026-01-02'], ['ann', '2026-01-02']] as [$member, $at]) {
            $seats->add(Seat::assign($guild, StableIdentifier::of($member, 'member'), $this->at($at)));
        }

        $seats->add(Seat::assign($other, StableIdentifier::of('ann', 'member'), $this->at('2026-01-01')));
        $this->entityManager->flush();
        $this->entityManager->clear();

        self::assertSame(['ann', 'bob', 'cat'], array_map(static fn (Seat $seat): string => $seat->member, $seats->holders($guild->id)));
        self::assertSame(['ann', 'bob'], array_map(static fn (Seat $seat): string => $seat->member, $seats->holders($guild->id, 2)));
        self::assertSame(3, $seats->count($guild->id));
        self::assertSame(0, $seats->count('none'));
        self::assertSame('bob', $seats->find($guild->id, 'bob')?->member);
        self::assertNull($seats->find($guild->id, 'eve'));
        self::assertTrue($seats->holdsSeat($guild->id, 'ann', 1));
        self::assertFalse($seats->holdsSeat($guild->id, 'bob', 1));
        self::assertTrue($seats->holdsSeat($guild->id, 'bob', 2));
        self::assertFalse($seats->holdsSeat($guild->id, 'cat', 2));
        self::assertTrue($seats->holdsSeat($guild->id, 'cat', 3));
        self::assertFalse($seats->holdsSeat($guild->id, 'eve', 3));

        $seats->remove($seats->find($guild->id, 'ann') ?? self::fail());
        $this->entityManager->flush();
        $this->entityManager->clear();

        self::assertTrue($seats->holdsSeat($guild->id, 'bob', 1));
        self::assertTrue($seats->holdsSeat($other->id, 'ann', 1));
    }

    private function subscribe(string $subscriber, string $offer, string $at): Subscription
    {
        $subscription = Subscription::start($this->offers->find($offer) ?? self::fail(), $subscriber, $this->at($at));
        $this->subscriptions->add($subscription);

        return $subscription;
    }

    private function offer(string $code, int $rank, int $price, int $trialDays): Offer
    {
        return Offer::create($code, 'plans', $rank, ucfirst($code), Money::of($price, Currency::of('CAD')), BillingPeriod::of(BillingUnit::Month), $trialDays, 'digital');
    }

    /**
     * @param list<Subscription> $found
     *
     * @return list<string>
     */
    private function ids(array $found): array
    {
        return array_map(static fn (Subscription $subscription): string => $subscription->id, $found);
    }

    private function at(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date.'T00:00:00+00:00');
    }
}
