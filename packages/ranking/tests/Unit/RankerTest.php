<?php

declare(strict_types=1);

namespace Phil\Ranking\Tests\Unit;

use DateTimeImmutable;
use Generator;
use Phil\Ranking\Entry;
use Phil\Ranking\Exception\InvalidInput;
use Phil\Ranking\Explanation;
use Phil\Ranking\Period;
use Phil\Ranking\Ranked;
use Phil\Ranking\Ranker;
use Phil\Ranking\RankingPolicy;
use Phil\Ranking\Sort;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Ranker::class)]
#[CoversClass(Entry::class)]
#[CoversClass(Explanation::class)]
#[CoversClass(InvalidInput::class)]
#[CoversClass(Period::class)]
#[CoversClass(Ranked::class)]
#[CoversClass(RankingPolicy::class)]
#[CoversClass(Sort::class)]
final class RankerTest extends TestCase
{
    private const float DELTA = 1e-12;

    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2027-03-02T10:00:00Z');
    }

    public function testHotHalvesTheWeightOfTheScoreEveryHalfLife(): void
    {
        $ranker = new Ranker();

        // A score of 8 weighs log10(10) = 1, a score of 98 weighs log10(100) = 2.
        self::assertEqualsWithDelta(1.0, $ranker->key(Sort::Hot, $this->entry('a', 8, 0), $this->now), self::DELTA);
        self::assertEqualsWithDelta(0.5 ** 0.5, $ranker->key(Sort::Hot, $this->entry('b', 8, 6), $this->now), self::DELTA);
        self::assertEqualsWithDelta(1.0, $ranker->key(Sort::Hot, $this->entry('c', 98, 12), $this->now), self::DELTA);
        self::assertEqualsWithDelta(0.25, $ranker->key(Sort::Hot, $this->entry('d', 8, 24), $this->now), self::DELTA);
    }

    public function testHotWeighsTheScoreOnALogarithm(): void
    {
        $ranker = new Ranker();

        self::assertEqualsWithDelta(log10(2), $ranker->key(Sort::Hot, $this->entry('new', 0, 0), $this->now), self::DELTA);
        self::assertEqualsWithDelta(0.0, $ranker->key(Sort::Hot, $this->entry('minus-one', -1, 0), $this->now), self::DELTA);
        self::assertSame(0.0, $ranker->key(Sort::Hot, $this->entry('buried', -40, 0), $this->now));
    }

    public function testAFuturePublicationIsAsFreshAsNow(): void
    {
        $entry = new Entry('scheduled', 8, 0, $this->now->modify('+3 hours'));

        self::assertEqualsWithDelta(1.0, new Ranker()->key(Sort::Hot, $entry, $this->now), self::DELTA);
    }

    public function testADecayingKeyIsZeroFromTheHorizonOn(): void
    {
        $ranker = new Ranker(new RankingPolicy(horizonHours: 24.0));

        self::assertSame(0.0, $ranker->key(Sort::Hot, $this->entry('old', 8, 24), $this->now));
        self::assertEqualsWithDelta(0.5 ** (23 / 12), $ranker->key(Sort::Hot, $this->entry('young', 8, 23), $this->now), self::DELTA);
        self::assertGreaterThan(0.0, $ranker->key(Sort::Hot, $this->entry('almost', 8, 23.99), $this->now));
    }

    public function testTheHalfLifeIsTunable(): void
    {
        $ranker = new Ranker(new RankingPolicy(halfLifeHours: 6.0));

        self::assertEqualsWithDelta(0.25, $ranker->key(Sort::Hot, $this->entry('a', 8, 12), $this->now), self::DELTA);
    }

    public function testActiveMeasuresTheAgeFromTheLatestActivity(): void
    {
        $ranker = new Ranker();
        $entry = new Entry('a', 8, 0, $this->now->modify('-24 hours'), $this->now->modify('-3 hours'));

        self::assertEqualsWithDelta(0.5 ** 0.25, $ranker->key(Sort::Active, $entry, $this->now), self::DELTA);
        self::assertEqualsWithDelta(0.25, $ranker->key(Sort::Hot, $entry, $this->now), self::DELTA);
    }

    public function testActiveIsHotWithoutActivity(): void
    {
        $ranker = new Ranker();
        $quiet = $this->entry('quiet', 8, 6);
        $early = new Entry('early', 8, 0, $this->now->modify('-6 hours'), $this->now->modify('-9 hours'));

        self::assertEqualsWithDelta(0.5 ** 0.5, $ranker->key(Sort::Active, $quiet, $this->now), self::DELTA);
        self::assertEqualsWithDelta(0.5 ** 0.5, $ranker->key(Sort::Active, $early, $this->now), self::DELTA);
    }

    public function testAnActivityBumpsAnEntryOnlyWithinTheBumpWindow(): void
    {
        $entry = new Entry('necro', 8, 0, $this->now->modify('-72 hours'), $this->now->modify('-1 hour'));

        // Bumped no later than 48 hours after its publication: 24 hours ago.
        self::assertEqualsWithDelta(0.25, new Ranker()->key(Sort::Active, $entry, $this->now), self::DELTA);
        self::assertEqualsWithDelta(0.5 ** (1 / 12), new Ranker(new RankingPolicy(bumpWindowHours: null))->key(Sort::Active, $entry, $this->now), self::DELTA);
        self::assertSame((float) $this->now->modify('-24 hours')->getTimestamp(), new Ranker()->key(Sort::NewComments, $entry, $this->now));
    }

    public function testScaledDividesHotByTheSizeOfTheCommunity(): void
    {
        $ranker = new Ranker();
        $small = new Entry('small', 8, 0, $this->now, null, 0);
        $large = new Entry('large', 8, 0, $this->now, null, 90);
        $huge = new Entry('huge', 8, 0, $this->now->modify('-12 hours'), null, 9_990);

        self::assertEqualsWithDelta(1.0, $ranker->key(Sort::Scaled, $small, $this->now), self::DELTA);
        self::assertEqualsWithDelta(0.5, $ranker->key(Sort::Scaled, $large, $this->now), self::DELTA);
        self::assertEqualsWithDelta(0.125, $ranker->key(Sort::Scaled, $huge, $this->now), self::DELTA);
    }

    public function testControversialFavoursManyVotesEvenlySplit(): void
    {
        $ranker = new Ranker();

        self::assertEqualsWithDelta(60.0, $ranker->key(Sort::Controversial, $this->votes('even', 30, 30), $this->now), self::DELTA);
        self::assertEqualsWithDelta(50 ** 0.25, $ranker->key(Sort::Controversial, $this->votes('uneven', 40, 10), $this->now), self::DELTA);
        self::assertEqualsWithDelta(50 ** 0.25, $ranker->key(Sort::Controversial, $this->votes('reversed', 10, 40), $this->now), self::DELTA);
        self::assertSame(0.0, $ranker->key(Sort::Controversial, $this->votes('loved', 5, 0), $this->now));
        self::assertSame(0.0, $ranker->key(Sort::Controversial, $this->votes('hated', 0, 5), $this->now));
        self::assertSame(0.0, $ranker->key(Sort::Controversial, $this->votes('silent', 0, 0), $this->now));
        self::assertEqualsWithDelta(2.0, $ranker->key(Sort::Controversial, $this->votes('pair', 1, 1), $this->now), self::DELTA);
    }

    public function testTopIsTheScore(): void
    {
        $ranker = new Ranker();

        self::assertSame(7.0, $ranker->key(Sort::Top, $this->votes('a', 12, 5), $this->now));
        self::assertSame(-3.0, $ranker->key(Sort::Top, $this->votes('b', 0, 3), $this->now));
    }

    public function testBestIsTheLowerBoundOfTheShareOfVotesFor(): void
    {
        $ranker = new Ranker();

        self::assertEqualsWithDelta(0.722459831233383, $ranker->key(Sort::Best, $this->votes('ten', 10, 0), $this->now), 1e-12);
        self::assertEqualsWithDelta(0.206543291473893, $ranker->key(Sort::Best, $this->votes('one', 1, 0), $this->now), 1e-12);
        self::assertEqualsWithDelta(0.825632695632335, $ranker->key(Sort::Best, $this->votes('mostly', 90, 10), $this->now), 1e-12);
        self::assertEqualsWithDelta(0.0, $ranker->key(Sort::Best, $this->votes('against', 0, 5), $this->now), 1e-12);
        self::assertSame(0.0, $ranker->key(Sort::Best, $this->votes('none', 0, 0), $this->now));
        self::assertEqualsWithDelta(10 / 11, new Ranker(new RankingPolicy(confidence: 1.0))->key(Sort::Best, $this->votes('ten', 10, 0), $this->now), 1e-12);
    }

    public function testNewAndNewCommentsAreInstants(): void
    {
        $ranker = new Ranker();
        $published = $this->now->modify('-10 hours');
        $entry = new Entry('a', 0, 0, $published, $this->now->modify('-2 hours'));

        self::assertSame((float) $published->getTimestamp(), $ranker->key(Sort::New, $entry, $this->now));
        self::assertSame((float) $this->now->modify('-2 hours')->getTimestamp(), $ranker->key(Sort::NewComments, $entry, $this->now));
        self::assertSame((float) $published->getTimestamp(), $ranker->key(Sort::NewComments, $this->entry('b', 0, 10), $this->now));
    }

    public function testRankSortsByKeyThenByPublicationThenByIdentifier(): void
    {
        $older = new Entry('older', 0, 0, $this->now->modify('-2 hours'));
        $newer = new Entry('newer', 0, 0, $this->now->modify('-1 hour'));
        $b = new Entry('b', 0, 0, $this->now->modify('-1 hour'));
        $high = new Entry('high', 5, 0, $this->now->modify('-3 hours'));

        $ranked = new Ranker()->rank(Sort::Top, [$older, $newer, $high, $b], $this->now);

        self::assertSame(['high', 'b', 'newer', 'older'], array_map(static fn (Ranked $r): string => $r->entry->id, $ranked));
        self::assertSame([1, 2, 3, 4], array_map(static fn (Ranked $r): int => $r->position, $ranked));
        self::assertSame([5.0, 0.0, 0.0, 0.0], array_map(static fn (Ranked $r): float => $r->key, $ranked));
        self::assertSame($high, $ranked[0]->entry);
    }

    public function testRankComparesIdentifiersAsBytes(): void
    {
        $published = $this->now->modify('-1 hour');
        $entries = [new Entry('9', 0, 0, $published), new Entry('10', 0, 0, $published), new Entry('1e1', 0, 0, $published)];

        $ranked = new Ranker()->rank(Sort::New, $entries, $this->now);

        self::assertSame(['10', '1e1', '9'], array_map(static fn (Ranked $r): string => $r->entry->id, $ranked));
    }

    public function testRankKeepsTheGivenOrderOfEntriesThatTieOnEverything(): void
    {
        $published = $this->now->modify('-1 hour');
        $first = new Entry('same', 0, 0, $published);
        $second = new Entry('same', 0, 0, $published);
        $third = new Entry('same', 0, 0, $published);

        $ranked = new Ranker()->rank(Sort::Top, [$first, $second, $third], $this->now);

        self::assertSame($first, $ranked[0]->entry);
        self::assertSame($second, $ranked[1]->entry);
        self::assertSame($third, $ranked[2]->entry);
    }

    public function testRankPutsTheHighestKeyFirst(): void
    {
        $ranked = new Ranker()->rank(Sort::Hot, [$this->entry('stale', 8, 24), $this->entry('fresh', 8, 1), $this->entry('mid', 8, 6)], $this->now);

        self::assertSame(['fresh', 'mid', 'stale'], array_map(static fn (Ranked $r): string => $r->entry->id, $ranked));
        self::assertEqualsWithDelta(0.25, $ranked[2]->key, self::DELTA);
    }

    public function testRankKeepsTheEntriesOfThePeriod(): void
    {
        $edge = $this->entry('edge', 1, 24);
        $before = $this->entry('before', 9, 24.001);
        $after = $this->entry('after', 2, 1);
        $future = new Entry('future', 0, 0, $this->now->modify('+1 hour'));

        $day = new Ranker()->rank(Sort::Top, [$before, $edge, $after, $future], $this->now, Period::Day);
        $all = new Ranker()->rank(Sort::Top, [$before, $edge, $after, $future], $this->now);

        self::assertSame(['after', 'edge', 'future'], array_map(static fn (Ranked $r): string => $r->entry->id, $day));
        self::assertSame(['before', 'after', 'edge', 'future'], array_map(static fn (Ranked $r): string => $r->entry->id, $all));
    }

    public function testRankAcceptsAnIterableAndAnEmptyList(): void
    {
        $generator = (function (): Generator {
            yield $this->entry('a', 1, 1);
        })();

        self::assertCount(1, new Ranker()->rank(Sort::Top, $generator, $this->now));
        self::assertSame([], new Ranker()->rank(Sort::Top, [], $this->now));
    }

    public function testRankRefusesMoreEntriesThanThePolicyAllows(): void
    {
        $ranker = new Ranker(new RankingPolicy(maxEntries: 2));
        $entries = [$this->entry('a', 1, 2), $this->entry('b', 1, 2)];

        self::assertCount(2, $ranker->rank(Sort::Top, $entries, $this->now));
        self::assertCount(0, $ranker->rank(Sort::Top, $entries, $this->now, Period::Hour));

        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('One call sorts at most 2 entries.');

        $ranker->rank(Sort::Top, [...$entries, $this->entry('c', 1, 2)], $this->now, Period::Hour);
    }

    public function testExplainNamesTheTermsOfHot(): void
    {
        $explanation = new Ranker()->explain(Sort::Hot, $this->entry('a', 8, 6), $this->now);

        self::assertSame(Sort::Hot, $explanation->sort);
        self::assertEqualsWithDelta(0.5 ** 0.5, $explanation->key, self::DELTA);
        self::assertSame(['score', 'weight', 'age_hours', 'decay'], array_keys($explanation->terms));
        self::assertSame(8, $explanation->terms['score']);
        self::assertEqualsWithDelta(1.0, $explanation->terms['weight'], self::DELTA);
        self::assertEqualsWithDelta(6.0, $explanation->terms['age_hours'], self::DELTA);
        self::assertEqualsWithDelta(0.5 ** 0.5, $explanation->terms['decay'], self::DELTA);
    }

    public function testExplainNamesTheTermsOfActive(): void
    {
        $entry = new Entry('a', 98, 0, $this->now->modify('-30 hours'), $this->now->modify('-12 hours'));
        $explanation = new Ranker()->explain(Sort::Active, $entry, $this->now);

        self::assertSame(['score' => 98, 'weight' => 2.0, 'hours_since_bump' => 12.0, 'decay' => 0.5], $explanation->terms);
        self::assertEqualsWithDelta(1.0, $explanation->key, self::DELTA);
    }

    public function testExplainNamesTheTermsOfScaled(): void
    {
        $entry = new Entry('a', 8, 0, $this->now->modify('-12 hours'), null, 90);
        $explanation = new Ranker()->explain(Sort::Scaled, $entry, $this->now);

        self::assertSame(['score' => 8, 'weight' => 1.0, 'age_hours' => 12.0, 'decay' => 0.5, 'community_members' => 90, 'divisor' => 2.0], $explanation->terms);
        self::assertEqualsWithDelta(0.25, $explanation->key, self::DELTA);
    }

    public function testExplainNamesTheTermsOfTheVoteSorts(): void
    {
        $ranker = new Ranker();
        $entry = $this->votes('a', 40, 10);

        self::assertSame(['upvotes' => 40, 'downvotes' => 10, 'votes' => 50, 'balance' => 0.25], $ranker->explain(Sort::Controversial, $entry, $this->now)->terms);
        self::assertSame(['upvotes' => 0, 'downvotes' => 0, 'votes' => 0, 'balance' => 0.0], $ranker->explain(Sort::Controversial, $this->votes('b', 0, 0), $this->now)->terms);
        self::assertSame(['upvotes' => 40, 'downvotes' => 10, 'confidence' => 1.96], $ranker->explain(Sort::Best, $entry, $this->now)->terms);
        self::assertSame(['score' => 30], $ranker->explain(Sort::Top, $entry, $this->now)->terms);
        self::assertSame(30.0, $ranker->explain(Sort::Top, $entry, $this->now)->key);
    }

    public function testExplainNamesTheInstantsOfTheNewSorts(): void
    {
        $ranker = new Ranker();
        $published = $this->now->modify('-10 hours');
        $entry = new Entry('a', 0, 0, $published, $this->now->modify('-2 hours'));

        self::assertSame(['published_at' => $published->getTimestamp()], $ranker->explain(Sort::New, $entry, $this->now)->terms);
        self::assertSame(['bumped_at' => $this->now->modify('-2 hours')->getTimestamp()], $ranker->explain(Sort::NewComments, $entry, $this->now)->terms);
    }

    public function testAStoredKeyNeedsRefreshingUntilTheHorizonAfterTheLatestBump(): void
    {
        $ranker = new Ranker();
        $published = new DateTimeImmutable('2027-03-01T10:00:00Z');
        $entry = new Entry('a', 3, 0, $published, new DateTimeImmutable('2027-03-02T10:00:00Z'));
        $until = new DateTimeImmutable('2027-03-09T10:00:00Z');

        self::assertSame($until->getTimestamp(), $ranker->refreshUntil($entry)->getTimestamp());
        self::assertTrue($ranker->needsRefresh($entry, $until->modify('-1 second')));
        self::assertFalse($ranker->needsRefresh($entry, $until));
        self::assertFalse($ranker->needsRefresh($entry, $until->modify('+1 day')));
        self::assertSame(0.0, $ranker->key(Sort::Active, $entry, $until));
        self::assertGreaterThan(0.0, $ranker->key(Sort::Active, $entry, $until->modify('-1 second')));
    }

    public function testTheRefreshHorizonFollowsThePolicy(): void
    {
        $published = new DateTimeImmutable('2027-03-01T10:00:00Z');
        $ranker = new Ranker(new RankingPolicy(bumpWindowHours: 1.5, horizonHours: 0.5));
        $entry = new Entry('a', 3, 0, $published, new DateTimeImmutable('2027-03-05T10:00:00Z'));

        self::assertSame('2027-03-01T12:00:00+00:00', $ranker->refreshUntil($entry)->format(\DATE_ATOM));
        self::assertSame('2027-03-01T10:30:00+00:00', $ranker->refreshUntil($this->entryAt('b', $published))->format(\DATE_ATOM));
    }

    public function testDurationsAreRoundedToTheNearestSecond(): void
    {
        $published = new DateTimeImmutable('2027-03-01T10:00:00Z');
        $entry = $this->entryAt('a', $published);

        // 0.0002 hours are 0.72 seconds, rounded up; 0.0001 hours are 0.36 seconds, rounded down.
        self::assertSame($published->getTimestamp() + 1, new Ranker(new RankingPolicy(horizonHours: 0.0002))->refreshUntil($entry)->getTimestamp());
        self::assertSame($published->getTimestamp(), new Ranker(new RankingPolicy(horizonHours: 0.0001))->refreshUntil($entry)->getTimestamp());
    }

    private function entry(string $id, int $score, float $hoursAgo): Entry
    {
        $published = $this->now->setTimestamp($this->now->getTimestamp() - (int) round($hoursAgo * 3_600));

        return $score < 0 ? new Entry($id, 0, -$score, $published) : new Entry($id, $score, 0, $published);
    }

    private function entryAt(string $id, DateTimeImmutable $published): Entry
    {
        return new Entry($id, 0, 0, $published);
    }

    private function votes(string $id, int $up, int $down): Entry
    {
        return new Entry($id, $up, $down, $this->now->modify('-1 hour'));
    }
}
