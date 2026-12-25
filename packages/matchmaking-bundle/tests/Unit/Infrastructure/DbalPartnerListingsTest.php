<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use Override;
use Phil\Listings\Criteria;
use Phil\Listings\Criterion;
use Phil\Listings\Exception\InvalidListing;
use Phil\Listings\KindPolicy;
use Phil\Listings\Listing;
use Phil\Listings\ListingId;
use Phil\Listings\ListingKind;
use Phil\Listings\ListingStatus;
use Phil\Listings\Location;
use Phil\Listings\MemberId;
use Phil\Listings\ModerationReason;
use Phil\Listings\Title;
use Phil\MatchmakingBundle\Application\Matchmaking;
use Phil\MatchmakingBundle\Domain\AcceptanceMode;
use Phil\MatchmakingBundle\Domain\Exception\StoredRowUnreadable;
use Phil\MatchmakingBundle\Domain\PlacePreference;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\DbalPartnerListings;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\MatchmakingTables;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\StoredRows;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\InsertCountingConnection;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\MatchmakingDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DbalPartnerListings::class)]
#[CoversClass(StoredRowUnreadable::class)]
#[UsesClass(MatchmakingTables::class)]
#[UsesClass(StoredRows::class)]
#[UsesClass(PlacePreference::class)]
final class DbalPartnerListingsTest extends TestCase
{
    private const string PREFIX = 'app_partners_';

    private const string TABLE = 'app_partners_listing';

    private DateTimeImmutable $at;

    private KindPolicy $partners;

    private InsertCountingConnection $connection;

    private DbalPartnerListings $store;

    #[Override]
    protected function setUp(): void
    {
        $this->at = new DateTimeImmutable('2026-12-09T12:00:00Z');
        $this->partners = KindPolicy::of(ListingKind::of('partners'), lifetimeDays: 30);
        $this->connection = MatchmakingDatabase::connect(self::PREFIX);
        $this->store = new DbalPartnerListings($this->connection, self::PREFIX);
    }

    public function testAListingComesBackWholeInUtcToTheSecond(): void
    {
        $toronto = new DateTimeZone('America/Toronto');
        $listing = Listing::restore(
            ListingId::of('L-1'),
            ListingKind::of('partners'),
            MemberId::of('ann'),
            Title::of('Players wanted, « débutants » welcome'),
            Criteria::of([Criterion::choice('system', ['dnd-5e', 'fate']), Criterion::range('players', 2, 5), Criterion::flag('beginners', false)]),
            Location::area('Montréal', '1234 rue Saint-Denis'),
            16,
            ListingStatus::Hidden,
            new DateTimeImmutable('2026-12-01 08:30:15.75', $toronto),
            new DateTimeImmutable('2026-12-02 09:00:00', $toronto),
            new DateTimeImmutable('2027-01-01 00:00:00.5 UTC'),
            2,
            new DateTimeImmutable('2026-12-28 10:00:00 UTC'),
            [MemberId::of('bob'), MemberId::of('cat')],
            ModerationReason::of('spam'),
        );

        $this->store->save($listing);
        $read = $this->store->get(ListingId::of('L-1'));

        self::assertNotNull($read);
        self::assertSame('L-1', $read->id->value);
        self::assertSame('partners', $read->kind->value);
        self::assertSame('ann', $read->author->value);
        self::assertSame('Players wanted, « débutants » welcome', $read->title->value);
        self::assertEquals($listing->criteria, $read->criteria);
        self::assertSame(
            '[{"name":"system","type":"choice","choices":["dnd-5e","fate"]},{"name":"players","type":"range","min":2,"max":5},{"name":"beginners","type":"flag","flag":false}]',
            $this->connection->fetchOne('SELECT criteria FROM '.self::TABLE),
        );
        self::assertSame('["bob","cat"]', $this->connection->fetchOne('SELECT reporters FROM '.self::TABLE));
        self::assertSame('Montréal', $read->location->area);
        self::assertSame('1234 rue Saint-Denis', $read->location->exact);
        self::assertSame(16, $read->minimumAge);
        self::assertSame(ListingStatus::Hidden, $read->status);
        self::assertSame('2026-12-01 13:30:15.000000 UTC', $read->createdAt->format('Y-m-d H:i:s.u T'));
        self::assertSame('2026-12-02 14:00:00 UTC', $read->publishedAt?->format('Y-m-d H:i:s T'));
        self::assertSame('2027-01-01 00:00:00.000000 UTC', $read->expiresAt?->format('Y-m-d H:i:s.u T'));
        self::assertSame(2, $read->extensions);
        self::assertSame('2026-12-28 10:00:00 UTC', $read->remindedAt?->format('Y-m-d H:i:s T'));
        self::assertSame(['bob', 'cat'], array_map(static fn (MemberId $reporter): string => $reporter->value, $read->reporters));
        self::assertSame('spam', $read->moderationReason?->value);
        self::assertNull($this->store->get(ListingId::of('L-2')));
    }

    public function testADraftOnlineComesBackWithoutItsEmptyValues(): void
    {
        $this->store->save($this->draft('L-1'));
        $read = $this->store->get(ListingId::of('L-1'));

        self::assertNotNull($read);
        self::assertTrue($read->location->isOnline());
        self::assertNull($read->location->exact);
        self::assertNull($read->minimumAge);
        self::assertSame(ListingStatus::Draft, $read->status);
        self::assertNull($read->publishedAt);
        self::assertNull($read->expiresAt);
        self::assertNull($read->remindedAt);
        self::assertSame([], $read->reporters);
        self::assertNull($read->moderationReason);
        self::assertSame([], $read->criteria->all());
    }

    public function testASaveUpdatesTheRowItFindsWithoutInsertingAndKeepsTheAcceptance(): void
    {
        $this->store->save($this->draft('L-1'));
        $this->store->saveAcceptance(ListingId::of('L-1'), AcceptanceMode::Instant);
        $this->store->save($this->draft('L-1')->submit($this->partners, $this->at));

        self::assertSame(1, $this->connection->inserts);
        self::assertSame(ListingStatus::Published, $this->store->get(ListingId::of('L-1'))?->status);
        self::assertSame(AcceptanceMode::Instant, $this->store->acceptanceOf(ListingId::of('L-1')));
        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM '.self::TABLE));
    }

    public function testAnAddedListingNeverReplacesAnother(): void
    {
        self::assertTrue($this->store->add($this->draft('L-1')));
        self::assertFalse($this->store->add($this->published('L-1', $this->at)));

        self::assertSame(ListingStatus::Draft, $this->store->get(ListingId::of('L-1'))?->status);
    }

    public function testAnAcceptanceIsNoneUntilChosenAndThenTheLastChosen(): void
    {
        $this->store->save($this->draft('L-1'));

        self::assertNull($this->store->acceptanceOf(ListingId::of('L-1')));
        self::assertNull($this->store->acceptanceOf(ListingId::of('L-2')));

        $this->store->saveAcceptance(ListingId::of('L-1'), AcceptanceMode::Instant);
        $this->store->saveAcceptance(ListingId::of('L-1'), AcceptanceMode::Application);
        $this->store->saveAcceptance(ListingId::of('L-2'), AcceptanceMode::Instant);

        self::assertSame(AcceptanceMode::Application, $this->store->acceptanceOf(ListingId::of('L-1')));
        self::assertNull($this->store->acceptanceOf(ListingId::of('L-2')), 'A mode for no saved listing is not kept.');
    }

    public function testVisibleListingsOfTheKindComeNewestFirst(): void
    {
        $this->store->save($this->published('L-1', $this->at));
        $this->store->save($this->published('L-2', $this->at->modify('+1 hour')));
        $this->store->save($this->published('L-0', $this->at->modify('+1 hour')));
        $this->store->save($this->published('L-3', $this->at, policy: KindPolicy::of(ListingKind::of('jobs'))));
        $this->store->save($this->published('L-4', $this->at->modify('-40 days')));
        $this->store->save($this->published('L-5', $this->at->modify('-30 days')->modify('+2 hours')));
        $this->store->save($this->draft('L-6'));

        self::assertSame(['L-0', 'L-2', 'L-1'], $this->ids($this->store->visible($this->partners->kind, PlacePreference::online(), $this->at->modify('+2 hours'))));
        self::assertSame(['L-0', 'L-2', 'L-1', 'L-5'], $this->ids($this->store->visible($this->partners->kind, PlacePreference::online(), $this->at->modify('+2 hours')->modify('-1 second'))));
    }

    public function testVisibleListingsAreThoseThePlaceAdmitsWhateverTheCaseOfTheirArea(): void
    {
        $this->store->save($this->published('L-1', $this->at));
        $this->store->save($this->published('L-2', $this->at, Location::area('MONTRÉAL')));
        $this->store->save($this->published('L-3', $this->at, Location::area('Laval')));

        $later = $this->at->modify('+1 hour');

        self::assertSame(['L-1'], $this->ids($this->store->visible($this->partners->kind, PlacePreference::online(), $later)));
        self::assertSame(['L-2'], $this->ids($this->store->visible($this->partners->kind, PlacePreference::near('montréal'), $later)));
        self::assertSame(['L-1', 'L-2'], $this->ids($this->store->visible($this->partners->kind, PlacePreference::nearOrOnline('Montréal'), $later)));
    }

    public function testASearchReadsAtMostTheListingsTheServiceScans(): void
    {
        $this->connection->beginTransaction();

        for ($i = 0; $i <= Matchmaking::MAX_SCANNED; ++$i) {
            $this->store->save($this->published(\sprintf('L-%04d', $i), $this->at));
        }

        $this->connection->commit();

        self::assertCount(Matchmaking::MAX_SCANNED, $this->store->visible($this->partners->kind, PlacePreference::online(), $this->at));
    }

    public function testTheListingsExpiringByAnInstantComeSoonestFirstUpToTheLimit(): void
    {
        $this->store->save($this->published('L-1', $this->at->modify('+2 days')));
        $this->store->save($this->published('L-2', $this->at));
        $this->store->save($this->published('L-0', $this->at));
        $this->store->save($this->published('L-3', $this->at->modify('+3 days')));
        $this->store->save($this->published('L-4', $this->at, policy: KindPolicy::of(ListingKind::of('jobs'))));
        $this->store->save($this->draft('L-5'));

        $by = $this->at->modify('+32 days');

        self::assertSame(['L-0', 'L-2', 'L-1'], $this->ids($this->store->expiringBy($this->partners->kind, $by, 10)));
        self::assertSame(['L-0'], $this->ids($this->store->expiringBy($this->partners->kind, $by, 1)));
        self::assertSame(['L-0', 'L-2'], $this->ids($this->store->expiringBy($this->partners->kind, $this->at->modify('+30 days'), 10)));
    }

    public function testTheDefaultPrefix(): void
    {
        $store = new DbalPartnerListings(MatchmakingDatabase::connect());
        $store->save($this->draft('L-1'));

        self::assertNotNull($store->get(ListingId::of('L-1')));
    }

    /**
     * @return iterable<string, array{string, mixed, non-empty-string}>
     */
    public static function unreadable(): iterable
    {
        yield 'an unknown status' => ['status', 'lost', 'The column "status" of a row of "app_partners_listing" holds a value matchmaking does not write.'];
        yield 'criteria that are not JSON' => ['criteria', '{', 'The column "criteria"'];
        yield 'criteria that are not a list' => ['criteria', '"choice"', 'The column "criteria"'];
        yield 'a criterion of no type' => ['criteria', '[{"name":"system"}]', 'The column "criteria"'];
        yield 'a criterion that is not an object' => ['criteria', '["system"]', 'The column "criteria"'];
        yield 'a criterion of an unknown type' => ['criteria', '[{"name":"system","type":"set"}]', 'The column "criteria"'];
        yield 'a choice without its choices' => ['criteria', '[{"name":"system","type":"choice"}]', 'The column "criteria"'];
        yield 'a choice of numbers' => ['criteria', '[{"name":"system","type":"choice","choices":[5]}]', 'The column "criteria"'];
        yield 'choices as an object' => ['criteria', '[{"name":"system","type":"choice","choices":{"a":"fate"}}]', 'The column "criteria"'];
        yield 'a range of text' => ['criteria', '[{"name":"players","type":"range","min":"2","max":5}]', 'The column "criteria"'];
        yield 'a flag of a number' => ['criteria', '[{"name":"beginners","type":"flag","flag":1}]', 'The column "criteria"'];
        yield 'a name that is a number' => ['criteria', '[{"name":7,"type":"flag","flag":true}]', 'The column "criteria"'];
        yield 'criteria nested too deep' => ['criteria', '[[[[[[[[["deep"]]]]]]]]]', 'The column "criteria"'];
        yield 'reporters that are not a list' => ['reporters', '{"a":"bob"}', 'The column "reporters"'];
        yield 'reporters that are not text' => ['reporters', '[1]', 'The column "reporters"'];
        yield 'reporters that are not an array' => ['reporters', '"bob"', 'The column "reporters"'];
        yield 'a creation that is not an instant' => ['created_at', 'yesterday', 'The column "created_at"'];
        yield 'an extension count that is not a number' => ['extensions', 'two', 'The column "extensions"'];
        yield 'a minimum age that is not a number' => ['minimum_age', 'teen', 'The column "minimum_age"'];
        yield 'a criterion name phil/listings refuses' => ['criteria', '[{"name":"System","type":"flag","flag":true}]', 'A row of "app_partners_listing" holds values matchmaking does not write.'];
        yield 'a title phil/listings refuses' => ['title', '', 'A row of "app_partners_listing" holds values'];
        yield 'a negative extension count' => ['extensions', -1, 'A row of "app_partners_listing" holds values'];
        yield 'a moderation reason phil/listings refuses' => ['moderation_reason', 'Spam!', 'A row of "app_partners_listing" holds values'];
    }

    /**
     * @param non-empty-string $message
     */
    #[DataProvider('unreadable')]
    public function testAListingTheBundleDidNotWriteIsRefused(string $column, mixed $value, string $message): void
    {
        $this->store->save($this->published('L-1', $this->at));
        $this->connection->update(self::TABLE, [$column => $value], ['id' => 'L-1']);

        try {
            $this->store->get(ListingId::of('L-1'));
            self::fail('The listing was read.');
        } catch (StoredRowUnreadable $storedRowUnreadable) {
            self::assertStringStartsWith($message, $storedRowUnreadable->getMessage());
        }
    }

    public function testARowPhilListingsRefusesKeepsTheReason(): void
    {
        $this->store->save($this->published('L-1', $this->at));
        $this->connection->update(self::TABLE, ['author' => '-ann'], ['id' => 'L-1']);

        try {
            $this->store->get(ListingId::of('L-1'));
            self::fail('The listing was read.');
        } catch (StoredRowUnreadable $storedRowUnreadable) {
            self::assertInstanceOf(InvalidListing::class, $storedRowUnreadable->getPrevious());
        }
    }

    public function testCriteriaDeeperThanTheBundleWritesAreNotDecoded(): void
    {
        $this->store->save($this->published('L-1', $this->at));
        $this->connection->update(self::TABLE, ['criteria' => '[{"name":"system","type":"choice","choices":[["fate"]]}]'], ['id' => 'L-1']);

        try {
            $this->store->get(ListingId::of('L-1'));
            self::fail('The listing was read.');
        } catch (StoredRowUnreadable $storedRowUnreadable) {
            self::assertInstanceOf(JsonException::class, $storedRowUnreadable->getPrevious());
        }
    }

    public function testAnAcceptanceTheBundleDidNotWriteIsRefused(): void
    {
        $this->store->save($this->draft('L-1'));
        $this->connection->update(self::TABLE, ['acceptance' => 'maybe'], ['id' => 'L-1']);

        $this->expectExceptionObject(StoredRowUnreadable::column(self::TABLE, 'acceptance'));

        $this->store->acceptanceOf(ListingId::of('L-1'));
    }

    private function draft(string $id): Listing
    {
        return Listing::draft(ListingId::of($id), $this->partners, MemberId::of('ann'), Title::of('Players wanted'), Criteria::of(), Location::online(), null, $this->at);
    }

    private function published(string $id, DateTimeImmutable $at, ?Location $location = null, ?KindPolicy $policy = null): Listing
    {
        $policy ??= $this->partners;

        return Listing::draft(ListingId::of($id), $policy, MemberId::of('ann'), Title::of('Players wanted'), Criteria::of(), $location ?? Location::online(), null, $at)->submit($policy, $at);
    }

    /**
     * @param iterable<Listing> $listings
     *
     * @return list<string>
     */
    private function ids(iterable $listings): array
    {
        $ids = [];

        foreach ($listings as $listing) {
            $ids[] = $listing->id->value;
        }

        return $ids;
    }
}
