<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\TrustLevels\Activity;
use Phil\TrustLevels\InMemoryTrustStore;
use Phil\TrustLevels\PinKind;
use Phil\TrustLevels\TrustLadder;
use Phil\TrustLevels\TrustLevels;
use Phil\TrustLevelsBundle\Application\EvaluationReport;
use Phil\TrustLevelsBundle\Application\Evaluations;
use Phil\TrustLevelsBundle\Application\Exception\ActivityUnavailable;
use Phil\TrustLevelsBundle\Application\Exception\TrustLevelsBundleExceptionInterface;
use Phil\TrustLevelsBundle\Application\NoMemberLocks;
use Phil\TrustLevelsBundle\Tests\Unit\Fixture\ListedActivities;
use Phil\TrustLevelsBundle\Tests\Unit\Fixture\RecordingLocks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Evaluations::class)]
#[CoversClass(EvaluationReport::class)]
#[CoversClass(ActivityUnavailable::class)]
#[CoversClass(NoMemberLocks::class)]
final class EvaluationsTest extends TestCase
{
    private InMemoryTrustStore $store;

    private TrustLevels $trust;

    private RecordingLocks $locks;

    #[Override]
    protected function setUp(): void
    {
        $clock = new MockClock('2026-06-01 12:00:00 UTC');
        $this->store = new InMemoryTrustStore();
        $this->trust = new TrustLevels(TrustLadder::default(), $this->store, $clock);
        $this->locks = new RecordingLocks();
    }

    public function testAMemberClimbsFromTheActivityUnderTheirLock(): void
    {
        $evaluations = $this->evaluations(new ListedActivities(['member-1' => $this->activity(3)]));

        $change = $evaluations->evaluate('member-1');

        self::assertNotNull($change);
        self::assertSame('basic', $change->to);
        self::assertSame('basic', $this->trust->levelOf('member-1'));
        self::assertSame(['member-1'], $this->locks->members);
    }

    public function testTheActivityIsReadInsideTheLock(): void
    {
        $locks = $this->locks;
        $source = new class($locks) extends ListedActivities {
            public ?bool $readUnderLock = null;

            public function __construct(private readonly RecordingLocks $locks)
            {
                parent::__construct();
            }

            #[Override]
            public function activityOf(string $member): ?Activity
            {
                $this->readUnderLock = $this->locks->held;

                return null;
            }
        };

        self::assertNull($this->evaluations($source)->evaluate('member-1'));
        self::assertTrue($source->readUnderLock);
    }

    public function testAMemberTheSourceDoesNotKnowIsLeftAsTheyStand(): void
    {
        $evaluations = $this->evaluations(new ListedActivities());

        self::assertNull($evaluations->evaluate('member-1'));
        self::assertNull($this->store->find('member-1'));
    }

    public function testEveryMemberIsEvaluatedPageAfterPage(): void
    {
        $source = new ListedActivities([
            'member-1' => $this->activity(3),
            'member-2' => $this->activity(0),
            'member-3' => $this->activity(5),
            'member-4' => null,
            'member-5' => $this->activity(1),
        ]);

        $report = $this->evaluations($source)->evaluateAll(2);

        self::assertSame(5, $report->evaluated);
        self::assertSame(3, $report->changed);
        self::assertSame(0, $report->skipped);
        self::assertSame([[null, 2], ['member-2', 2], ['member-4', 2]], $source->pages);
        self::assertSame('newcomer', $this->trust->levelOf('member-2'));
        self::assertSame('basic', $this->trust->levelOf('member-5'));
    }

    public function testAFullLastPageAsksForOneMorePage(): void
    {
        $source = new ListedActivities(['member-1' => $this->activity(1), 'member-2' => $this->activity(1)]);

        $report = $this->evaluations($source)->evaluateAll(2);

        self::assertSame(2, $report->evaluated);
        self::assertSame([[null, 2], ['member-2', 2]], $source->pages);
    }

    public function testAMemberTheLibraryRefusesIsSkippedAndTheOthersEvaluated(): void
    {
        $source = new ListedActivities([
            'someone@example.com' => $this->activity(3),
            'member-2' => $this->activity(3),
        ]);

        $report = $this->evaluations($source)->evaluateAll();

        self::assertEquals(new EvaluationReport(1, 1, 1), $report);
        self::assertSame('basic', $this->trust->levelOf('member-2'));
    }

    public function testTheBatchIsBounded(): void
    {
        $source = new ListedActivities();
        $evaluations = $this->evaluations($source);

        $evaluations->evaluateAll(0);
        $evaluations->evaluateAll(Evaluations::MAX_BATCH + 1);
        $evaluations->evaluateAll(Evaluations::MAX_BATCH);
        $evaluations->evaluateAll(1);

        self::assertSame([[null, 1], [null, Evaluations::MAX_BATCH], [null, Evaluations::MAX_BATCH], [null, 1]], $source->pages);
    }

    public function testTheDefaultBatchIsFiveHundred(): void
    {
        $source = new ListedActivities();

        $this->evaluations($source)->evaluateAll();
        iterator_to_array($this->evaluations($source)->members());

        self::assertSame([[null, 500], [null, 500]], $source->pages);
    }

    public function testASourceThatDoesNotMovePastItsLastMemberEndsTheRun(): void
    {
        $source = new class(['member-1' => null, 'member-2' => null]) extends ListedActivities {
            #[Override]
            public function members(?string $after, int $limit): array
            {
                $this->pages[] = [$after, $limit];

                return ['member-1', 'member-2'];
            }
        };

        self::assertSame(['member-1', 'member-2'], iterator_to_array($this->evaluations($source)->members(2), false));
        self::assertSame([[null, 2], ['member-2', 2]], $source->pages);
    }

    public function testAGrantAndARestrictionRunUnderTheMembersLock(): void
    {
        $evaluations = $this->evaluations(new ListedActivities());

        $granted = $evaluations->grant('member-1', 'member', 'moderator-1', 'Runs the study group');
        $restricted = $evaluations->restrict('member-2', 'newcomer', 'moderator-1', 'Spam');

        self::assertSame('member', $granted?->to);
        self::assertNull($restricted);
        $pin = $this->trust->stateOf('member-1')->pin;
        self::assertNotNull($pin);
        self::assertSame(PinKind::Granted, $pin->kind);
        self::assertSame('Runs the study group', $pin->reason);
        self::assertSame('moderator-1', $pin->by);
        self::assertSame(PinKind::Restricted, $this->trust->stateOf('member-2')->pin?->kind);
        self::assertSame(['member-1', 'member-2'], $this->locks->members);
    }

    public function testAReleaseLetsTheActivityDecideAgain(): void
    {
        $evaluations = $this->evaluations(new ListedActivities(['member-1' => $this->activity(3)]));
        $evaluations->restrict('member-1', 'newcomer', 'moderator-1', 'Spam');
        self::assertNull($evaluations->evaluate('member-1'));

        $change = $evaluations->release('member-1', 'Appeal upheld');

        self::assertSame('basic', $change?->to);
        self::assertSame('Appeal upheld', $change->note);
        self::assertNull($this->trust->stateOf('member-1')->pin);
        self::assertSame(['member-1', 'member-1', 'member-1'], $this->locks->members);
    }

    public function testAReleaseOfAMemberTheSourceDoesNotKnowIsRefused(): void
    {
        $evaluations = $this->evaluations(new ListedActivities());
        $evaluations->grant('member-1', 'member', 'moderator-1', 'Runs the study group');

        try {
            $evaluations->release('member-1', 'The group ended');
            self::fail('The release was not refused.');
        } catch (ActivityUnavailable $activityUnavailable) {
            self::assertInstanceOf(TrustLevelsBundleExceptionInterface::class, $activityUnavailable);
            self::assertSame('The activity source does not know the member: the level cannot be released to the activity.', $activityUnavailable->getMessage());
        }

        self::assertSame(PinKind::Granted, $this->trust->stateOf('member-1')->pin?->kind);
    }

    public function testWithoutLocksTheWorkRunsAtOnce(): void
    {
        $evaluations = new Evaluations($this->trust, new ListedActivities(['member-1' => $this->activity(1)]));

        self::assertSame('basic', $evaluations->evaluate('member-1')?->to);
        self::assertSame(42, new NoMemberLocks()->synchronized('member-1', static fn (): int => 42));
    }

    public function testAnEmptyReportCountsNothing(): void
    {
        self::assertEquals(new EvaluationReport(0, 0, 0), new EvaluationReport());
    }

    private function evaluations(ListedActivities $source): Evaluations
    {
        return new Evaluations($this->trust, $source, $this->locks);
    }

    private function activity(int $approved): Activity
    {
        return new Activity(new DateTimeImmutable('2026-01-01 00:00:00 UTC'), ['approved_contributions' => $approved]);
    }
}
