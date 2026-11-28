<?php

declare(strict_types=1);

namespace Phil\Ranking\Tests\Unit;

use DateTimeImmutable;
use Phil\Ranking\Entry;
use Phil\Ranking\Exception\InvalidInput;
use Phil\Ranking\Exception\RankingException;
use Phil\Ranking\Explanation;
use Phil\Ranking\Period;
use Phil\Ranking\Ranked;
use Phil\Ranking\RankingPolicy;
use Phil\Ranking\Sort;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Entry::class)]
#[CoversClass(InvalidInput::class)]
#[CoversClass(Explanation::class)]
#[CoversClass(Period::class)]
#[CoversClass(Ranked::class)]
#[CoversClass(RankingPolicy::class)]
#[CoversClass(Sort::class)]
final class ModelTest extends TestCase
{
    public function testAnEntryKeepsItsSignals(): void
    {
        $published = new DateTimeImmutable('2027-03-01T10:00:00Z');
        $activity = new DateTimeImmutable('2027-03-01T12:00:00Z');
        $entry = new Entry('thread-1', 12, 5, $published, $activity, 40);

        self::assertSame('thread-1', $entry->id);
        self::assertSame(12, $entry->upvotes);
        self::assertSame(5, $entry->downvotes);
        self::assertSame($published, $entry->publishedAt);
        self::assertSame($activity, $entry->lastActivityAt);
        self::assertSame(40, $entry->communityMembers);
        self::assertSame(7, $entry->score());
        self::assertSame(17, $entry->votes());
    }

    public function testAnEntryHasNoActivityAndAnUnknownCommunityByDefault(): void
    {
        $entry = new Entry('e', 0, 3, new DateTimeImmutable('2027-03-01T10:00:00Z'));

        self::assertNull($entry->lastActivityAt);
        self::assertSame(0, $entry->communityMembers);
        self::assertSame(-3, $entry->score());
        self::assertSame(3, $entry->votes());
    }

    public function testAnEntryAcceptsItsBounds(): void
    {
        $entry = new Entry(str_repeat('a', Entry::MAX_ID_BYTES), Entry::MAX_COUNT, Entry::MAX_COUNT, new DateTimeImmutable(), null, Entry::MAX_COUNT);

        self::assertSame(2 * Entry::MAX_COUNT, $entry->votes());
        self::assertSame(0, $entry->score());
        self::assertSame(255, Entry::MAX_ID_BYTES);
        self::assertSame(1_000_000_000_000, Entry::MAX_COUNT);
    }

    /**
     * @return iterable<string, array{string, int, int, int, string}>
     */
    public static function invalidEntries(): iterable
    {
        yield 'empty identifier' => ['', 0, 0, 0, 'An entry identifier is 1 to 255 bytes.'];
        yield 'long identifier' => [str_repeat('a', 256), 0, 0, 0, 'An entry identifier is 1 to 255 bytes.'];
        yield 'negative upvotes' => ['e', -1, 0, 0, 'The upvotes of an entry are 0 to 1000000000000.'];
        yield 'too many upvotes' => ['e', Entry::MAX_COUNT + 1, 0, 0, 'The upvotes of an entry are 0 to 1000000000000.'];
        yield 'negative downvotes' => ['e', 0, -1, 0, 'The downvotes of an entry are 0 to 1000000000000.'];
        yield 'too many downvotes' => ['e', 0, Entry::MAX_COUNT + 1, 0, 'The downvotes of an entry are 0 to 1000000000000.'];
        yield 'negative members' => ['e', 0, 0, -1, 'The community members of an entry are 0 to 1000000000000.'];
        yield 'too many members' => ['e', 0, 0, Entry::MAX_COUNT + 1, 'The community members of an entry are 0 to 1000000000000.'];
    }

    #[DataProvider('invalidEntries')]
    public function testAnEntryRefusesValuesOutOfBounds(string $id, int $up, int $down, int $members, string $message): void
    {
        try {
            new Entry($id, $up, $down, new DateTimeImmutable(), null, $members);
            self::fail('The entry was accepted.');
        } catch (InvalidInput $invalidInput) {
            self::assertInstanceOf(RankingException::class, $invalidInput);
            self::assertSame($message, $invalidInput->getMessage());
        }
    }

    public function testThePolicyHasTheDefaultsOfACommunityForum(): void
    {
        $policy = new RankingPolicy();

        self::assertSame(12.0, $policy->halfLifeHours);
        self::assertSame(48.0, $policy->bumpWindowHours);
        self::assertSame(168.0, $policy->horizonHours);
        self::assertSame(1.96, $policy->confidence);
        self::assertSame(100_000, $policy->maxEntries);
    }

    public function testThePolicyAcceptsItsBounds(): void
    {
        $longest = new RankingPolicy(RankingPolicy::MAX_HOURS, RankingPolicy::MAX_HOURS, RankingPolicy::MAX_HOURS, 10.0, RankingPolicy::MAX_ENTRIES_LIMIT);
        $shortest = new RankingPolicy(0.001, null, 0.001, 0.001, 1);

        self::assertSame(87_600.0, $longest->halfLifeHours);
        self::assertSame(87_600.0, $longest->bumpWindowHours);
        self::assertSame(87_600.0, $longest->horizonHours);
        self::assertSame(10.0, $longest->confidence);
        self::assertSame(10_000_000, $longest->maxEntries);
        self::assertNull($shortest->bumpWindowHours);
        self::assertSame(1, $shortest->maxEntries);
    }

    /**
     * @return iterable<string, array{float, float|null, float, float, int, string}>
     */
    public static function invalidPolicies(): iterable
    {
        $halfLife = 'The half-life is more than 0 and at most 87600 hours.';
        $bump = 'The bump window is more than 0 and at most 87600 hours, or null.';
        $horizon = 'The horizon is more than 0 and at most 87600 hours.';
        $confidence = 'The confidence of the best sort is a z-score more than 0 and at most 10.';
        $entries = 'One call sorts 1 to 10000000 entries.';

        yield 'zero half-life' => [0.0, 48.0, 168.0, 1.96, 10, $halfLife];
        yield 'long half-life' => [87_600.1, 48.0, 168.0, 1.96, 10, $halfLife];
        yield 'NaN half-life' => [\NAN, 48.0, 168.0, 1.96, 10, $halfLife];
        yield 'zero bump window' => [12.0, 0.0, 168.0, 1.96, 10, $bump];
        yield 'long bump window' => [12.0, 87_600.1, 168.0, 1.96, 10, $bump];
        yield 'zero horizon' => [12.0, 48.0, 0.0, 1.96, 10, $horizon];
        yield 'infinite horizon' => [12.0, 48.0, \INF, 1.96, 10, $horizon];
        yield 'zero confidence' => [12.0, 48.0, 168.0, 0.0, 10, $confidence];
        yield 'high confidence' => [12.0, 48.0, 168.0, 10.01, 10, $confidence];
        yield 'NaN confidence' => [12.0, 48.0, 168.0, \NAN, 10, $confidence];
        yield 'no entries' => [12.0, 48.0, 168.0, 1.96, 0, $entries];
        yield 'too many entries' => [12.0, 48.0, 168.0, 1.96, 10_000_001, $entries];
    }

    #[DataProvider('invalidPolicies')]
    public function testThePolicyRefusesValuesOutOfBounds(float $halfLife, ?float $bump, float $horizon, float $confidence, int $entries, string $message): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains($message);

        new RankingPolicy($halfLife, $bump, $horizon, $confidence, $entries);
    }

    public function testPeriodsHaveFixedLengths(): void
    {
        self::assertSame(3_600, Period::Hour->seconds());
        self::assertSame(86_400, Period::Day->seconds());
        self::assertSame(604_800, Period::Week->seconds());
        self::assertSame(2_592_000, Period::Month->seconds());
        self::assertSame(31_536_000, Period::Year->seconds());
        self::assertNull(Period::All->seconds());
    }

    public function testAPeriodStartsItsLengthBeforeNow(): void
    {
        $now = new DateTimeImmutable('2027-03-08T10:00:00Z');

        self::assertSame('2027-03-01T10:00:00+00:00', Period::Week->since($now)?->format(\DATE_ATOM));
        self::assertSame('2027-03-08T09:00:00+00:00', Period::Hour->since($now)?->format(\DATE_ATOM));
        self::assertNull(Period::All->since($now));
        self::assertSame(Period::Month, Period::from('month'));
    }

    public function testOnlyTheTimeWeighedSortsDecay(): void
    {
        $decaying = array_values(array_filter(Sort::cases(), static fn (Sort $sort): bool => $sort->decays()));

        self::assertSame([Sort::Hot, Sort::Active, Sort::Scaled], $decaying);
        self::assertSame(Sort::NewComments, Sort::from('new_comments'));
        self::assertCount(8, Sort::cases());
    }

    public function testRankedAndExplanationKeepWhatTheyAreGiven(): void
    {
        $entry = new Entry('e', 1, 0, new DateTimeImmutable());
        $ranked = new Ranked($entry, 2.5, 3);
        $explanation = new Explanation(Sort::Top, 1.0, ['score' => 1]);

        self::assertSame($entry, $ranked->entry);
        self::assertSame(2.5, $ranked->key);
        self::assertSame(3, $ranked->position);
        self::assertSame(Sort::Top, $explanation->sort);
        self::assertSame(1.0, $explanation->key);
        self::assertSame(['score' => 1], $explanation->terms);
    }
}
