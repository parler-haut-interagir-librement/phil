<?php

declare(strict_types=1);

namespace Phil\Reputation\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Reputation\Entry;
use Phil\Reputation\EntryType;
use Phil\Reputation\Event\ReputationChanged;
use Phil\Reputation\Event\SerialVotingDetected;
use Phil\Reputation\Exception\InvalidReputation;
use Phil\Reputation\Exception\SelfRecognitionRefused;
use Phil\Reputation\HistoryLine;
use Phil\Reputation\Identifier;
use Phil\Reputation\InMemoryReputationStore;
use Phil\Reputation\RecognitionKind;
use Phil\Reputation\Reputation;
use Phil\Reputation\ReputationChange;
use Phil\Reputation\ReputationRules;
use Phil\Reputation\Standing;
use Phil\Reputation\Tests\Unit\Fixture\RecordingDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Reputation::class)]
#[CoversClass(Standing::class)]
#[CoversClass(ReputationChange::class)]
#[CoversClass(HistoryLine::class)]
#[CoversClass(Entry::class)]
#[CoversClass(ReputationChanged::class)]
#[CoversClass(SerialVotingDetected::class)]
#[CoversClass(SelfRecognitionRefused::class)]
final class ReputationTest extends TestCase
{
    private MockClock $clock;

    private InMemoryReputationStore $store;

    private RecordingDispatcher $events;

    private Reputation $reputation;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-01 10:00:00', 'UTC');
        $this->store = new InMemoryReputationStore();
        $this->events = new RecordingDispatcher();
        $this->reputation = new Reputation(ReputationRules::default(), $this->store, $this->clock, $this->events);
    }

    public function testANewMemberStandsAtTheStartingPoints(): void
    {
        $standing = $this->reputation->standingOf('ada');

        self::assertSame('ada', $standing->member);
        self::assertSame(1, $standing->points);
        self::assertSame(0, $standing->earnedToday);
        self::assertSame(200, $standing->leftToday);
        self::assertSame(1, $this->reputation->pointsOf('ada'));
        self::assertEquals(ReputationRules::default(), $this->reputation->rules());
    }

    public function testARecognitionEarnsThePointsOfItsKind(): void
    {
        $change = $this->reputation->recognize('helpful', 'bob', 'ada', 'answer:1');

        self::assertInstanceOf(ReputationChange::class, $change);
        self::assertSame('ada', $change->member);
        self::assertSame(1, $change->from);
        self::assertSame(11, $change->to);
        self::assertSame(10, $change->delta());
        self::assertSame(EntryType::Recognition, $change->cause);
        self::assertEquals($this->clock->now(), $change->at);
        self::assertEquals([new ReputationChanged($change)], $this->events->events);

        $standing = $this->reputation->standingOf('ada');
        self::assertSame(11, $standing->points);
        self::assertSame(10, $standing->earnedToday);
        self::assertSame(190, $standing->leftToday);
    }

    public function testAPeerRecognizesAContributionOnce(): void
    {
        $this->reputation->recognize('helpful', 'bob', 'ada', 'answer:1');
        $recordedAt = $this->clock->now();
        $this->clock->modify('+1 hour');

        self::assertNull($this->reputation->recognize('helpful', 'bob', 'ada', 'answer:1'));
        self::assertEquals($recordedAt, $this->store->entriesOf('ada')[0]->at);
        self::assertSame(11, $this->reputation->pointsOf('ada'));
        self::assertCount(1, $this->events->events);
        self::assertCount(1, $this->store->entriesOf('ada'));
    }

    public function testAPeerMayGiveSeveralKindsAndRecognizeSeveralContributions(): void
    {
        $this->reputation->recognize('helpful', 'bob', 'ada', 'answer:1');
        $this->reputation->recognize('accepted', 'bob', 'ada', 'answer:1');
        $this->reputation->recognize('helpful', 'bob', 'ada', 'answer:2');
        $this->reputation->recognize('helpful', 'cy', 'ada', 'answer:1');

        self::assertSame(1 + 10 + 15 + 10 + 10, $this->reputation->pointsOf('ada'));
    }

    public function testNobodyRecognizesTheirOwnContribution(): void
    {
        $this->expectException(SelfRecognitionRefused::class);
        $this->expectExceptionMessageIsOrContains('The member "ada" cannot recognize their own contribution.');

        $this->reputation->recognize('helpful', 'ada', 'ada', 'answer:1');
    }

    public function testAnUnknownKindIsRefused(): void
    {
        $this->expectException(InvalidReputation::class);

        $this->reputation->recognize('downvote', 'bob', 'ada', 'answer:1');
    }

    public function testTheIdentifiersAreChecked(): void
    {
        $this->expectException(InvalidReputation::class);
        $this->expectExceptionMessageIsOrContains('A subject is');

        $this->reputation->recognize('helpful', 'bob', 'ada', 'answer 1');
    }

    public function testTheVoterIsChecked(): void
    {
        $this->expectException(InvalidReputation::class);
        $this->expectExceptionMessageIsOrContains('A member is');

        $this->reputation->recognize('helpful', 'bob@example.org', 'ada', 'answer:1');
    }

    public function testTheMemberIsChecked(): void
    {
        $this->expectException(InvalidReputation::class);
        $this->expectExceptionMessageIsOrContains('A member is');

        $this->reputation->recognize('helpful', 'bob', '', 'answer:1');
    }

    public function testTheDailyCapHoldsBackCappedPoints(): void
    {
        for ($voter = 1; $voter <= 20; ++$voter) {
            $this->reputation->recognize('helpful', 'voter-'.$voter, 'ada', 'answer:1');
        }

        self::assertSame(201, $this->reputation->pointsOf('ada'));
        self::assertNull($this->reputation->recognize('helpful', 'voter-21', 'ada', 'answer:1'));
        self::assertSame(201, $this->reputation->pointsOf('ada'));

        $standing = $this->reputation->standingOf('ada');
        self::assertSame(200, $standing->earnedToday);
        self::assertSame(0, $standing->leftToday);

        $latest = $this->reputation->historyOf('ada', 1)[0];
        self::assertSame(10, $latest->points);
        self::assertSame(0, $latest->counted);
    }

    public function testTheCapCountsWhatIsLeftOfTheDay(): void
    {
        $reputation = $this->reputationWith(new ReputationRules([new RecognitionKind('helpful', 10)], dailyCap: 25));
        $reputation->recognize('helpful', 'bob', 'ada', 'answer:1');
        $reputation->recognize('helpful', 'cy', 'ada', 'answer:1');

        $change = $reputation->recognize('helpful', 'dee', 'ada', 'answer:1');

        self::assertInstanceOf(ReputationChange::class, $change);
        self::assertSame(5, $change->delta());
        self::assertSame([5, 10, 10], array_map(static fn (HistoryLine $line): int => $line->counted, $reputation->historyOf('ada')));
    }

    public function testUncappedPointsCountPastTheCap(): void
    {
        $reputation = $this->reputationWith(new ReputationRules([new RecognitionKind('helpful', 10), new RecognitionKind('accepted', 15, false)], dailyCap: 10));
        $reputation->recognize('helpful', 'bob', 'ada', 'answer:1');
        $reputation->recognize('accepted', 'cy', 'ada', 'answer:2');
        $reputation->recognize('helpful', 'dee', 'ada', 'answer:3');

        self::assertSame(1 + 10 + 15, $reputation->pointsOf('ada'));
        self::assertSame(10, $reputation->standingOf('ada')->earnedToday);
    }

    public function testTheCapStartsAgainEachDay(): void
    {
        $reputation = $this->reputationWith(new ReputationRules([new RecognitionKind('helpful', 10)], dailyCap: 10));
        $reputation->recognize('helpful', 'bob', 'ada', 'answer:1');
        $reputation->recognize('helpful', 'cy', 'ada', 'answer:1');

        $this->clock->modify('+1 day');

        self::assertSame(0, $reputation->standingOf('ada')->earnedToday);
        self::assertSame(10, $reputation->standingOf('ada')->leftToday);

        $reputation->recognize('helpful', 'dee', 'ada', 'answer:1');

        self::assertSame(21, $reputation->pointsOf('ada'));
        self::assertSame(10, $reputation->standingOf('ada')->earnedToday);
    }

    public function testADayStartsInTheTimeZoneOfTheRules(): void
    {
        $rules = new ReputationRules([new RecognitionKind('helpful', 10)], dailyCap: 10, timezone: new DateTimeZone('America/Toronto'));
        $reputation = $this->reputationWith($rules);
        $this->clock->modify('2026-12-02 03:00:00');
        $reputation->recognize('helpful', 'bob', 'ada', 'answer:1');
        $this->clock->modify('2026-12-02 04:30:00');
        $reputation->recognize('helpful', 'cy', 'ada', 'answer:1');
        $this->clock->modify('2026-12-02 06:00:00');
        $reputation->recognize('helpful', 'dee', 'ada', 'answer:1');

        self::assertSame(21, $reputation->pointsOf('ada'));
        self::assertSame(['2026-12-02', '2026-12-01', '2026-12-01'], array_map(static fn (Entry $entry): string => $entry->day, array_reverse($this->store->entriesOf('ada'))));
    }

    public function testAWithdrawnRecognitionTakesBackWhatItGave(): void
    {
        $this->reputation->recognize('helpful', 'bob', 'ada', 'answer:1');
        $change = $this->reputation->retract('helpful', 'bob', 'ada', 'answer:1');

        self::assertInstanceOf(ReputationChange::class, $change);
        self::assertSame(11, $change->from);
        self::assertSame(1, $change->to);
        self::assertSame(EntryType::Recognition, $change->cause);
        self::assertSame([], $this->store->entriesOf('ada'));
        self::assertCount(2, $this->events->events);
    }

    public function testWithdrawingLetsARecognitionHeldBackByTheCapCount(): void
    {
        $reputation = $this->reputationWith(new ReputationRules([new RecognitionKind('helpful', 10)], dailyCap: 20));
        $reputation->recognize('helpful', 'bob', 'ada', 'answer:1');
        $reputation->recognize('helpful', 'cy', 'ada', 'answer:1');
        $reputation->recognize('helpful', 'dee', 'ada', 'answer:1');

        self::assertNull($reputation->retract('helpful', 'bob', 'ada', 'answer:1'));
        self::assertSame(21, $reputation->pointsOf('ada'));
        self::assertSame([10, 10], array_map(static fn (HistoryLine $line): int => $line->counted, $reputation->historyOf('ada')));
    }

    public function testWithdrawingWhatWasNeverGivenChangesNothing(): void
    {
        $this->reputation->recognize('helpful', 'bob', 'ada', 'answer:1');

        self::assertNull($this->reputation->retract('helpful', 'bob', 'ada', 'answer:2'));
        self::assertNull($this->reputation->retract('a-kind-no-longer-in-the-rules', 'bob', 'ada', 'answer:1'));
        self::assertSame(11, $this->reputation->pointsOf('ada'));
    }

    public function testWithdrawingChecksThePeers(): void
    {
        $this->expectException(SelfRecognitionRefused::class);

        $this->reputation->retract('helpful', 'ada', 'ada', 'answer:1');
    }

    public function testSerialVotingIsAnnulledForTheDay(): void
    {
        for ($i = 1; $i <= 4; ++$i) {
            $this->reputation->recognize('helpful', 'bob', 'ada', 'answer:'.$i);
        }

        self::assertSame(41, $this->reputation->pointsOf('ada'));
        self::assertSame([], array_filter($this->store->entriesOf('ada'), static fn (Entry $entry): bool => $entry->annulled));

        $change = $this->reputation->recognize('helpful', 'bob', 'ada', 'answer:5');

        self::assertInstanceOf(ReputationChange::class, $change);
        self::assertSame(41, $change->from);
        self::assertSame(1, $change->to);
        self::assertEquals(new SerialVotingDetected('bob', 'ada', '2026-12-01', 5), $this->events->events[4]);
        self::assertEquals(new ReputationChanged($change), $this->events->events[5]);
        self::assertCount(6, $this->events->events);

        foreach ($this->reputation->historyOf('ada') as $line) {
            self::assertTrue($line->annulled);
            self::assertSame(0, $line->counted);
            self::assertSame(10, $line->points);
        }
    }

    public function testFurtherRecognitionsOfTheDayAreAnnulledWithoutANewWarning(): void
    {
        for ($i = 1; $i <= 5; ++$i) {
            $this->reputation->recognize('helpful', 'bob', 'ada', 'answer:'.$i);
        }

        $count = \count($this->events->events);

        self::assertNull($this->reputation->recognize('helpful', 'bob', 'ada', 'answer:6'));
        self::assertTrue($this->reputation->historyOf('ada', 1)[0]->annulled);

        $this->reputation->retract('helpful', 'bob', 'ada', 'answer:6');
        $this->reputation->retract('helpful', 'bob', 'ada', 'answer:5');
        $this->reputation->recognize('helpful', 'bob', 'ada', 'answer:7');

        self::assertCount($count, $this->events->events);
        self::assertSame(1, $this->reputation->pointsOf('ada'));
    }

    public function testSerialVotingCountsOnePeerForOneMemberOnOneDay(): void
    {
        for ($i = 1; $i <= 4; ++$i) {
            $this->reputation->recognize('helpful', 'bob', 'ada', 'answer:'.$i);
            $this->reputation->recognize('helpful', 'bob', 'cy', 'answer:'.$i);
            $this->reputation->recognize('helpful', 'dee', 'ada', 'answer:'.$i);
        }

        $this->clock->modify('+1 day');
        $this->reputation->recognize('helpful', 'bob', 'ada', 'answer:5');
        $this->reputation->markNotHelpful('bob', 'ada', 'answer:6');

        self::assertSame(1 + 90, $this->reputation->pointsOf('ada'));
        self::assertSame(41, $this->reputation->pointsOf('cy'));
        self::assertSame([], array_filter($this->events->events, static fn (object $event): bool => $event instanceof SerialVotingDetected));
    }

    #[TestWith([2])]
    #[TestWith([3])]
    public function testTheThresholdComesFromTheRules(int $threshold): void
    {
        $reputation = $this->reputationWith(new ReputationRules([new RecognitionKind('helpful', 10)], serialThreshold: $threshold));

        for ($i = 1; $i < $threshold; ++$i) {
            $reputation->recognize('helpful', 'bob', 'ada', 'answer:'.$i);
        }

        self::assertSame(1 + 10 * ($threshold - 1), $reputation->pointsOf('ada'));

        $reputation->recognize('helpful', 'bob', 'ada', 'answer:'.$threshold);

        self::assertSame(1, $reputation->pointsOf('ada'));
    }

    public function testAModeratorCorrectsWithAReason(): void
    {
        $change = $this->reputation->correct('ada', 50, 'mod', 'Answers moved from the former site');

        self::assertInstanceOf(ReputationChange::class, $change);
        self::assertSame(1, $change->from);
        self::assertSame(51, $change->to);
        self::assertSame(EntryType::Correction, $change->cause);
        self::assertEquals([new ReputationChanged($change)], $this->events->events);

        $line = $this->reputation->historyOf('ada')[0];
        self::assertSame(EntryType::Correction, $line->type);
        self::assertSame(50, $line->points);
        self::assertSame(50, $line->counted);
        self::assertSame('Answers moved from the former site', $line->reason);
        self::assertNull($line->kind);
        self::assertNull($line->subject);
        self::assertFalse($line->annulled);
        self::assertSame(0, $this->reputation->standingOf('ada')->earnedToday);
    }

    public function testACorrectionNeverTakesAMemberUnderTheFloor(): void
    {
        $this->reputation->recognize('helpful', 'bob', 'ada', 'answer:1');
        $change = $this->reputation->correct('ada', -100, 'mod', 'Plagiarized answer');

        self::assertInstanceOf(ReputationChange::class, $change);
        self::assertSame(1, $change->to);
        self::assertNull($this->reputation->correct('ada', -5, 'mod', 'Again'));

        $this->clock->modify('+1 day');
        $this->reputation->recognize('helpful', 'cy', 'ada', 'answer:2');

        self::assertSame(11, $this->reputation->pointsOf('ada'));
    }

    public function testTheFloorAppliesAtTheEndOfEachDay(): void
    {
        $this->reputation->correct('ada', -100, 'mod', 'Plagiarized answer');
        $this->reputation->recognize('helpful', 'bob', 'ada', 'answer:1');

        self::assertSame(1, $this->reputation->pointsOf('ada'));

        $this->clock->modify('+1 day');
        $this->reputation->recognize('helpful', 'cy', 'ada', 'answer:2');

        self::assertSame(11, $this->reputation->pointsOf('ada'));
    }

    public function testACorrectionCountsPastTheCap(): void
    {
        $reputation = $this->reputationWith(new ReputationRules([new RecognitionKind('helpful', 10)], dailyCap: 10));
        $reputation->recognize('helpful', 'bob', 'ada', 'answer:1');
        $reputation->correct('ada', 30, 'mod', 'Event volunteer');

        self::assertSame(41, $reputation->pointsOf('ada'));
    }

    public function testAFloorOfZeroIsKept(): void
    {
        $reputation = $this->reputationWith(new ReputationRules([new RecognitionKind('helpful', 10)], 0, 0));
        $reputation->correct('ada', -3, 'mod', 'Test');

        self::assertSame(0, $reputation->pointsOf('ada'));
    }

    #[TestWith([100_000])]
    #[TestWith([-100_000])]
    #[TestWith([1])]
    #[TestWith([-1])]
    public function testACorrectionIsBounded(int $points): void
    {
        $this->reputation->correct('ada', $points, 'mod', 'Bound');

        self::assertSame(max(1, 1 + $points), $this->reputation->pointsOf('ada'));
    }

    #[TestWith([0])]
    #[TestWith([100_001])]
    #[TestWith([-100_001])]
    public function testACorrectionOutOfBoundsIsRefused(int $points): void
    {
        $this->expectException(InvalidReputation::class);
        $this->expectExceptionMessageIsOrContains('A correction is from 1 to 100000 points, up or down.');

        $this->reputation->correct('ada', $points, 'mod', 'Bound');
    }

    public function testNobodyCorrectsTheirOwnReputation(): void
    {
        $this->expectException(SelfRecognitionRefused::class);

        $this->reputation->correct('mod', 50, 'mod', 'Mine');
    }

    public function testACorrectionChecksItsReason(): void
    {
        $this->expectException(InvalidReputation::class);
        $this->expectExceptionMessageIsOrContains('A reason is');

        $this->reputation->correct('ada', 50, 'mod', ' ');
    }

    public function testACorrectionChecksItsModerator(): void
    {
        $this->expectException(InvalidReputation::class);
        $this->expectExceptionMessageIsOrContains('A member is');

        $this->reputation->correct('ada', 50, '', 'Reason');
    }

    public function testACorrectionChecksItsMember(): void
    {
        $this->expectException(InvalidReputation::class);
        $this->expectExceptionMessageIsOrContains('A member is');

        $this->reputation->correct("ada\n", 50, 'mod', 'Reason');
    }

    public function testEachCorrectionIsItsOwnEntry(): void
    {
        $this->reputation->correct('ada', 5, 'mod', 'One');
        $this->reputation->correct('ada', 5, 'mod', 'One');

        self::assertSame(11, $this->reputation->pointsOf('ada'));
    }

    public function testACorrectionSentTwiceUnderAKeyIsRecordedOnce(): void
    {
        self::assertInstanceOf(ReputationChange::class, $this->reputation->correct('ada', 5, 'mod', 'One', 'form-1'));
        $first = $this->clock->now();
        $this->clock->sleep(3600);
        self::assertNull($this->reputation->correct('ada', 5, 'mod', 'One', 'form-1'));
        self::assertSame(6, $this->reputation->pointsOf('ada'));
        self::assertEquals($first, $this->reputation->historyOf('ada')[0]->at);

        // Anything else than the same correction sent again is another one.
        $this->reputation->correct('ada', 5, 'mod', 'One', 'form-2');
        $this->reputation->correct('ada', 5, 'mod', 'Two', 'form-1');
        $this->reputation->correct('ada', 5, 'max', 'One', 'form-1');
        $this->reputation->correct('ada', 6, 'mod', 'One', 'form-1');
        $this->reputation->correct('bob', 5, 'mod', 'One', 'form-1');
        self::assertCount(5, $this->reputation->historyOf('ada'));
        self::assertSame(6, $this->reputation->pointsOf('bob'));
    }

    public function testNotHelpfulIsAPrivateSignalWorthNoPoints(): void
    {
        $this->reputation->markNotHelpful('bob', 'ada', 'answer:1');
        $this->reputation->markNotHelpful('bob', 'ada', 'answer:1');
        $this->reputation->markNotHelpful('cy', 'ada', 'answer:1');
        $this->reputation->markNotHelpful('cy', 'ada', '42');
        $this->reputation->recognize('helpful', 'dee', 'ada', 'answer:1');

        self::assertSame(11, $this->reputation->pointsOf('ada'));
        self::assertSame(['answer:1' => 2, '42' => 1], $this->reputation->notHelpfulOf('ada'));
        self::assertCount(1, $this->reputation->historyOf('ada'));
        self::assertCount(1, $this->events->events);

        $this->reputation->withdrawNotHelpful('bob', 'ada', 'answer:1');

        self::assertSame(['answer:1' => 1, '42' => 1], $this->reputation->notHelpfulOf('ada'));
        self::assertSame([], $this->reputation->notHelpfulOf('bob'));
    }

    public function testANotHelpfulKeepsWhenItWasFirstGiven(): void
    {
        $this->reputation->markNotHelpful('bob', 'ada', 'answer:1');
        $recordedAt = $this->clock->now();
        $this->clock->modify('+1 hour');
        $this->reputation->markNotHelpful('bob', 'ada', 'answer:1');

        self::assertCount(1, $this->store->entriesOf('ada'));
        self::assertEquals($recordedAt, $this->store->entriesOf('ada')[0]->at);
        self::assertSame(EntryType::NotHelpful, $this->store->entriesOf('ada')[0]->type);
        self::assertSame(0, $this->store->entriesOf('ada')[0]->points);
        self::assertFalse($this->store->entriesOf('ada')[0]->capped);
        self::assertFalse($this->store->entriesOf('ada')[0]->annulled);
        self::assertSame(64, \strlen($this->store->entriesOf('ada')[0]->id));
    }

    public function testNobodyMarksTheirOwnContributionNotHelpful(): void
    {
        $this->expectException(SelfRecognitionRefused::class);

        $this->reputation->markNotHelpful('ada', 'ada', 'answer:1');
    }

    public function testWithdrawingANotHelpfulChecksThePeers(): void
    {
        $this->expectException(SelfRecognitionRefused::class);

        $this->reputation->withdrawNotHelpful('ada', 'ada', 'answer:1');
    }

    public function testNotHelpfulOfChecksTheMember(): void
    {
        $this->expectException(InvalidReputation::class);

        $this->reputation->notHelpfulOf('');
    }

    public function testTheHistoryIsNewestFirstWithoutThePeers(): void
    {
        $this->reputation->recognize('helpful', 'bob', 'ada', 'answer:1');
        $this->clock->modify('+1 hour');
        $this->reputation->recognize('accepted', 'cy', 'ada', 'answer:1');
        $this->clock->modify('+1 hour');
        $this->reputation->correct('ada', -5, 'mod', 'Duplicate answer');

        $history = $this->reputation->historyOf('ada');

        self::assertSame([EntryType::Correction, EntryType::Recognition, EntryType::Recognition], array_map(static fn (HistoryLine $line): EntryType => $line->type, $history));
        self::assertSame('accepted', $history[1]->kind);
        self::assertSame('answer:1', $history[1]->subject);
        self::assertSame(15, $history[1]->counted);
        self::assertNull($history[1]->reason);
        self::assertFalse($history[1]->annulled);
        self::assertEquals(new DateTimeImmutable('2026-12-01 11:00:00', new DateTimeZone('UTC')), $history[1]->at);
        self::assertSame(-5, $history[0]->counted);
        self::assertSame([null, 'answer:1', 'answer:1'], array_map(static fn (HistoryLine $line): ?string => $line->subject, $history));
    }

    public function testTheHistoryIsLimited(): void
    {
        for ($i = 1; $i <= 3; ++$i) {
            $this->reputation->recognize('helpful', 'voter-'.$i, 'ada', 'answer:'.$i);
        }

        self::assertSame(['answer:3', 'answer:2'], array_map(static fn (HistoryLine $line): ?string => $line->subject, $this->reputation->historyOf('ada', 2)));
        self::assertCount(1, $this->reputation->historyOf('ada', 1));
        self::assertCount(3, $this->reputation->historyOf('ada', 500));
    }

    public function testTheHistoryGivesFiftyLinesByDefault(): void
    {
        for ($i = 1; $i <= 51; ++$i) {
            $this->reputation->recognize('helpful', 'voter-'.$i, 'ada', 'answer:'.$i);
        }

        $history = $this->reputation->historyOf('ada');

        self::assertCount(50, $history);
        self::assertSame('answer:51', $history[0]->subject);
        self::assertSame('answer:2', $history[49]->subject);
    }

    public function testAHistoryLineIsNotAnnulledByDefault(): void
    {
        $line = new HistoryLine(EntryType::Recognition, 10, 10, $this->clock->now());

        self::assertFalse($line->annulled);
    }

    public function testANewMemberStartsAtTheStartingPointsAboveTheFloor(): void
    {
        $rules = new ReputationRules([new RecognitionKind('helpful', 10)], startingPoints: 10, floor: 1);
        $reputation = new Reputation($rules, new InMemoryReputationStore(), $this->clock);

        self::assertSame(10, $reputation->pointsOf('ada'));
        self::assertSame(0, $reputation->standingOf('ada')->earnedToday);
    }

    public function testTheLimitSkipsNotHelpfulLines(): void
    {
        $this->reputation->recognize('helpful', 'bob', 'ada', 'answer:1');
        $this->reputation->markNotHelpful('cy', 'ada', 'answer:2');

        self::assertSame('answer:1', $this->reputation->historyOf('ada', 1)[0]->subject);
    }

    #[TestWith([0])]
    #[TestWith([501])]
    public function testTheHistoryLimitIsBounded(int $limit): void
    {
        $this->expectException(InvalidReputation::class);
        $this->expectExceptionMessageIsOrContains('A history gives 1 to 500 lines.');

        $this->reputation->historyOf('ada', $limit);
    }

    public function testTheHistoryChecksTheMember(): void
    {
        $this->expectException(InvalidReputation::class);

        $this->reputation->historyOf('');
    }

    public function testAForgottenVoterTakesBackEverythingTheyGave(): void
    {
        $this->reputation->recognize('helpful', 'bob', 'ada', 'answer:1');
        $this->reputation->recognize('helpful', 'bob', 'cy', 'answer:2');
        $this->reputation->recognize('helpful', 'dee', 'cy', 'answer:2');
        $this->reputation->markNotHelpful('bob', 'eve', 'answer:3');
        $this->reputation->correct('fay', 20, 'bob', 'Moderation');

        $dispatched = \count($this->events->events);

        $changes = $this->reputation->forgetVoter('bob');

        self::assertCount(2, $changes);
        self::assertSame(['ada', 'cy'], array_map(static fn (ReputationChange $change): string => $change->member, $changes));
        self::assertSame([11, 21], array_map(static fn (ReputationChange $change): int => $change->from, $changes));
        self::assertSame([1, 11], array_map(static fn (ReputationChange $change): int => $change->to, $changes));
        self::assertCount($dispatched + 2, $this->events->events);
        self::assertSame([], $this->reputation->notHelpfulOf('eve'));
        self::assertSame(21, $this->reputation->pointsOf('fay'));
    }

    public function testAForgottenVoterWithANumericIdentifierIsForgotten(): void
    {
        $this->reputation->recognize('helpful', '7', '42', 'answer:1');

        $changes = $this->reputation->forgetVoter('7');

        self::assertSame('42', $changes[0]->member);
        self::assertSame(1, $this->reputation->pointsOf('42'));
    }

    public function testForgettingAVoterChecksTheIdentifier(): void
    {
        $this->expectException(InvalidReputation::class);

        $this->reputation->forgetVoter('');
    }

    public function testAForgottenMemberLosesTheirLedger(): void
    {
        $this->reputation->recognize('helpful', 'bob', 'ada', 'answer:1');
        $this->reputation->markNotHelpful('bob', 'ada', 'answer:2');
        $this->reputation->forgetMember('ada');

        self::assertSame([], $this->store->entriesOf('ada'));
        self::assertSame(1, $this->reputation->pointsOf('ada'));
    }

    public function testForgettingAMemberChecksTheIdentifier(): void
    {
        $this->expectException(InvalidReputation::class);

        $this->reputation->forgetMember('');
    }

    public function testTheServiceWorksWithoutADispatcher(): void
    {
        $reputation = new Reputation(new ReputationRules([new RecognitionKind('helpful', 10)], serialThreshold: 2), $this->store, $this->clock);
        $reputation->recognize('helpful', 'bob', 'ada', 'answer:1');
        $reputation->recognize('helpful', 'bob', 'ada', 'answer:2');

        self::assertSame(1, $reputation->pointsOf('ada'));
    }

    public function testTheStandingChecksTheMember(): void
    {
        $this->expectException(InvalidReputation::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('1 to %d bytes', Identifier::MAX_MEMBER_LENGTH));

        $this->reputation->standingOf('');
    }

    public function testAnnullingKeepsWhatTheEntryRecorded(): void
    {
        $entry = new Entry('id', EntryType::Recognition, 'ada', 10, true, 'bob', new DateTimeImmutable('2026-12-01 10:00:00'), '2026-12-01', false, 'helpful', 'answer:1', 'Reason');

        self::assertEquals(new Entry('id', EntryType::Recognition, 'ada', 10, true, 'bob', new DateTimeImmutable('2026-12-01 10:00:00'), '2026-12-01', true, 'helpful', 'answer:1', 'Reason'), $entry->annul());
    }

    private function reputationWith(ReputationRules $rules): Reputation
    {
        return new Reputation($rules, $this->store, $this->clock, $this->events);
    }
}
