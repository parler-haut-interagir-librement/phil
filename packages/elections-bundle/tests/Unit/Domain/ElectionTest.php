<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\ElectionsBundle\Domain\Enum\DecisionKind;
use Phil\ElectionsBundle\Domain\Enum\ElectionPhase;
use Phil\ElectionsBundle\Domain\Exception\ActionNotAllowed;
use Phil\ElectionsBundle\Domain\Exception\InvalidElection;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\ElectionsBundle\Domain\ValueObject\Decision;
use Phil\ElectionsBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ElectionsBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Election::class)]
#[CoversClass(ActionNotAllowed::class)]
final class ElectionTest extends TestCase
{
    use AssertsThrown;

    public function testAnElectionChecksWhatItIsMadeOf(): void
    {
        $at = new DateTimeImmutable('2026-12-04 10:00:00 UTC');

        self::assertThrown(InvalidElection::class, null, static fn (): Election => new Election('nope', 'forum', 'Moderators', null, 1, World::schedule(), [], true, 'boss', $at));
        self::assertThrown(InvalidElection::class, null, static fn (): Election => new Election('01JDRZ0000000000000000000A', '-', 'Moderators', null, 1, World::schedule(), [], true, 'boss', $at));
        self::assertThrown(InvalidElection::class, null, static fn (): Election => new Election('01JDRZ0000000000000000000A', 'forum', 'Moderators', null, 1, World::schedule(), [], true, 'b@ss', $at));
        self::assertThrown(InvalidElection::class, null, static fn (): Election => new Election('01JDRZ0000000000000000000A', 'forum', 'Mo', null, 1, World::schedule(), [], true, 'boss', $at));
        self::assertThrown(InvalidElection::class, null, static fn (): Election => new Election('01JDRZ0000000000000000000A', 'forum', 'Moderators', "Bell\x07", 1, World::schedule(), [], true, 'boss', $at));
        self::assertThrown(InvalidElection::class, null, static fn (): Election => new Election('01JDRZ0000000000000000000A', 'forum', 'Moderators', null, 0, World::schedule(), [], true, 'boss', $at));
        self::assertThrown(InvalidElection::class, null, static fn (): Election => new Election('01JDRZ0000000000000000000A', 'forum', 'Moderators', null, 1, World::schedule(), ['?'], true, 'boss', $at));
        self::assertNull(self::election()->description());
    }

    public function testWhatAnElectionIsMadeOf(): void
    {
        $election = new Election('01JDRZ0000000000000000000A', 'forum', ' Moderators ', ' Two seats. ', 2, World::schedule(), ['Why?'], false, 'boss', new DateTimeImmutable('2026-12-04 10:00:00 UTC'));

        self::assertSame('01JDRZ0000000000000000000A', $election->id());
        self::assertSame('forum', $election->scope());
        self::assertSame('Moderators', $election->title());
        self::assertSame('Two seats.', $election->description());
        self::assertSame(2, $election->seats());
        self::assertEquals(World::schedule(), $election->schedule());
        self::assertSame(['Why?'], $election->questions());
        self::assertFalse($election->isAnonymous());
        self::assertSame('boss', $election->createdBy());
        self::assertEquals(new DateTimeImmutable('2026-12-04 10:00:00 UTC'), $election->createdAt());
        self::assertEquals(new DateTimeImmutable('2026-12-04 10:00:00 UTC'), $election->updatedAt());
        self::assertSame(ElectionPhase::Draft, $election->phase());
        self::assertSame(0, $election->revision());
    }

    public function testADraftOrAnAnnouncedElectionIsRevisedAndRescheduled(): void
    {
        $election = self::election();
        $election->revise(' Moderators 2028 ', ' Three. ', 3, ['Why?'], new DateTimeImmutable('2026-12-04 11:00:00 UTC'));

        self::assertSame('Moderators 2028', $election->title());
        self::assertSame('Three.', $election->description());
        self::assertSame(3, $election->seats());
        self::assertSame(['Why?'], $election->questions());
        self::assertEquals(new DateTimeImmutable('2026-12-04 11:00:00 UTC'), $election->updatedAt());

        $election->announce(new DateTimeImmutable('2026-12-04 12:00:00 UTC'));
        $schedule = World::schedule('2026-12-20 00:00:00 UTC');
        $election->reschedule($schedule, new DateTimeImmutable('2026-12-04 13:00:00 UTC'));

        self::assertSame($schedule, $election->schedule());
        self::assertEquals(new DateTimeImmutable('2026-12-04 13:00:00 UTC'), $election->updatedAt());

        $election->revise('Moderators 2029', ' ', 1, [], new DateTimeImmutable('2026-12-04 14:00:00 UTC'));

        self::assertNull($election->description());
        self::assertThrown(InvalidElection::class, null, static fn () => $election->revise('Mo', null, 1, [], new DateTimeImmutable('2026-12-04 15:00:00 UTC')));
        self::assertThrown(InvalidElection::class, null, static fn () => $election->revise('Moderators', "Bell\x07", 1, [], new DateTimeImmutable('2026-12-04 15:00:00 UTC')));
        self::assertThrown(InvalidElection::class, null, static fn () => $election->revise('Moderators', null, 21, [], new DateTimeImmutable('2026-12-04 15:00:00 UTC')));
        self::assertThrown(InvalidElection::class, null, static fn () => $election->revise('Moderators', null, 1, ['?'], new DateTimeImmutable('2026-12-04 15:00:00 UTC')));

        $election->openNominations(new DateTimeImmutable('2026-12-05 00:00:00 UTC'));

        self::assertThrown(ActionNotAllowed::class, 'An election is revised only before its nominations open.', static fn () => $election->revise('Other', null, 1, [], new DateTimeImmutable('2026-12-05 01:00:00 UTC')));
        self::assertThrown(ActionNotAllowed::class, 'An election is rescheduled only before its nominations open.', static fn () => $election->reschedule(World::schedule(), new DateTimeImmutable('2026-12-05 01:00:00 UTC')));
        self::assertSame('Moderators 2029', $election->title());
        self::assertSame($schedule, $election->schedule());
    }

    public function testTheBallotOpensThenClosesThenIsPublished(): void
    {
        $election = self::election();
        $election->announce(new DateTimeImmutable('2026-12-04 11:00:00 UTC'));
        $election->openNominations(new DateTimeImmutable('2026-12-05 00:00:00 UTC'));
        $election->closeNominations(new DateTimeImmutable('2026-12-10 00:00:00 UTC'));

        self::assertSame(ElectionPhase::Questionnaire, $election->phase());
        self::assertEquals(new DateTimeImmutable('2026-12-12 00:00:00 UTC'), $election->nextPhaseAt());

        $election->openVoting('poll-1', new DateTimeImmutable('2026-12-12 00:00:00 UTC'));

        self::assertSame(ElectionPhase::Voting, $election->phase());
        self::assertSame('poll-1', $election->pollId());
        self::assertEquals(new DateTimeImmutable('2026-12-12 00:00:00 UTC'), $election->updatedAt());

        $election->closeVoting(new DateTimeImmutable('2026-12-15 18:00:00 UTC'));

        self::assertSame(ElectionPhase::Counting, $election->phase());
        self::assertNull($election->nextPhaseAt());

        $election->publish(['01JDRZ0000000000000000001B', '01JDRZ0000000000000000001A'], new DateTimeImmutable('2026-12-16 00:00:00 UTC'));

        self::assertSame(ElectionPhase::Published, $election->phase());
        self::assertSame(['01JDRZ0000000000000000001B', '01JDRZ0000000000000000001A'], $election->elected());
        self::assertFalse($election->isAcclaimed());
        self::assertEquals(new DateTimeImmutable('2026-12-16 00:00:00 UTC'), $election->updatedAt());
    }

    public function testAnElectionWithoutMoreCandidatesThanSeatsIsAcclaimed(): void
    {
        $election = self::election();
        $election->announce(new DateTimeImmutable('2026-12-04 11:00:00 UTC'));
        $election->openNominations(new DateTimeImmutable('2026-12-05 00:00:00 UTC'));
        $election->closeNominations(new DateTimeImmutable('2026-12-10 00:00:00 UTC'));
        $election->acclaim(['01JDRZ0000000000000000001A'], new DateTimeImmutable('2026-12-12 00:00:00 UTC'));

        self::assertSame(ElectionPhase::Counting, $election->phase());
        self::assertTrue($election->isAcclaimed());
        self::assertSame(['01JDRZ0000000000000000001A'], $election->elected());
        self::assertNull($election->pollId());
        self::assertEquals(new DateTimeImmutable('2026-12-12 00:00:00 UTC'), $election->updatedAt());
    }

    public function testAPrimaryKeepsMoreFinalistsThanTheSeats(): void
    {
        $at = new DateTimeImmutable('2026-12-04 10:00:00 UTC');
        $primary = World::schedule(primary: true);

        self::assertSame(3, new Election('01JDRZ0000000000000000000A', 'forum', 'Moderators', null, 2, $primary, [], true, 'boss', $at)->finalists());
        self::assertThrown(InvalidElection::class, 'A primary keeps more finalists than the 3 seats.', static fn (): Election => new Election('01JDRZ0000000000000000000A', 'forum', 'Moderators', null, 3, $primary, [], true, 'boss', $at));
        self::assertThrown(ActionNotAllowed::class, 'The schedule of this election holds no primary.', static fn (): int => self::election()->finalists());

        $election = self::election();
        $election->reschedule($primary, $at);

        self::assertSame($primary, $election->schedule());
        self::assertThrown(InvalidElection::class, 'A primary keeps more finalists than the 3 seats.', static fn () => $election->revise('Moderators 2029', null, 3, [], $at));
        self::assertSame(1, $election->seats());
        self::assertSame('Moderators', $election->title());

        $election->revise('Moderators 2029', null, 2, [], $at);
        $election = new Election('01JDRZ0000000000000000000A', 'forum', 'Moderators', null, 3, World::schedule(), [], true, 'boss', $at);

        self::assertThrown(InvalidElection::class, 'A primary keeps more finalists than the 3 seats.', static fn () => $election->reschedule($primary, $at));
        self::assertEquals(World::schedule(), $election->schedule());
    }

    public function testThePrimaryOpensThenTheBallot(): void
    {
        $election = $this->primaryElection();

        self::assertTrue($election->awaitsPrimary());
        self::assertEquals(new DateTimeImmutable('2026-12-11 00:00:00 UTC'), $election->nextPhaseAt());

        $election->openPrimary('primary-poll', new DateTimeImmutable('2026-12-11 00:00:00 UTC'));

        self::assertSame(ElectionPhase::Primary, $election->phase());
        self::assertFalse($election->awaitsPrimary());
        self::assertSame('primary-poll', $election->primaryPollId());
        self::assertSame('primary-poll', $election->currentPollId());
        self::assertNull($election->pollId());
        self::assertEquals(new DateTimeImmutable('2026-12-11 00:00:00 UTC'), $election->updatedAt());
        self::assertEquals(new DateTimeImmutable('2026-12-12 00:00:00 UTC'), $election->nextPhaseAt());
        self::assertThrown(ActionNotAllowed::class, 'A primary is opened or skipped once, after the questionnaire its schedule holds.', static fn () => $election->openPrimary('again', new DateTimeImmutable('2026-12-11 01:00:00 UTC')));
        self::assertThrown(ActionNotAllowed::class, 'A primary is opened or skipped once, after the questionnaire its schedule holds.', static fn () => $election->skipPrimary(new DateTimeImmutable('2026-12-11 01:00:00 UTC')));

        $election->openVoting('ballot-poll', new DateTimeImmutable('2026-12-12 00:00:00 UTC'));

        self::assertSame(ElectionPhase::Voting, $election->phase());
        self::assertSame('ballot-poll', $election->currentPollId());
        self::assertSame('primary-poll', $election->primaryPollId());
    }

    public function testAnElectionIsAcclaimedAfterItsPrimary(): void
    {
        $election = $this->primaryElection();
        $election->openPrimary('primary-poll', new DateTimeImmutable('2026-12-11 00:00:00 UTC'));
        $election->acclaim(['01JDRZ0000000000000000001A'], new DateTimeImmutable('2026-12-12 00:00:00 UTC'));

        self::assertSame(ElectionPhase::Counting, $election->phase());
        self::assertTrue($election->isAcclaimed());
    }

    public function testASkippedPrimaryLeavesTheQuestionnaireUntilTheBallot(): void
    {
        $election = $this->primaryElection();
        $election->skipPrimary(new DateTimeImmutable('2026-12-11 00:00:00 UTC'));

        self::assertSame(ElectionPhase::Questionnaire, $election->phase());
        self::assertTrue($election->isPrimarySkipped());
        self::assertFalse($election->awaitsPrimary());
        self::assertNull($election->primaryPollId());
        self::assertEquals(new DateTimeImmutable('2026-12-11 00:00:00 UTC'), $election->updatedAt());
        self::assertEquals(new DateTimeImmutable('2026-12-12 00:00:00 UTC'), $election->nextPhaseAt());
        self::assertThrown(ActionNotAllowed::class, 'A primary is opened or skipped once, after the questionnaire its schedule holds.', static fn () => $election->openPrimary('poll', new DateTimeImmutable('2026-12-11 01:00:00 UTC')));

        $election->openVoting('ballot-poll', new DateTimeImmutable('2026-12-12 00:00:00 UTC'));

        self::assertSame(ElectionPhase::Voting, $election->phase());
    }

    public function testNoPrimaryWithoutOneInTheSchedule(): void
    {
        $election = self::election();
        $election->announce(new DateTimeImmutable('2026-12-04 11:00:00 UTC'));
        $election->openNominations(new DateTimeImmutable('2026-12-05 00:00:00 UTC'));
        $election->closeNominations(new DateTimeImmutable('2026-12-10 00:00:00 UTC'));

        self::assertFalse($election->awaitsPrimary());
        self::assertThrown(ActionNotAllowed::class, 'A primary is opened or skipped once, after the questionnaire its schedule holds.', static fn () => $election->openPrimary('poll', new DateTimeImmutable('2026-12-11 00:00:00 UTC')));
        self::assertThrown(ActionNotAllowed::class, 'A primary is opened or skipped once, after the questionnaire its schedule holds.', static fn () => $election->skipPrimary(new DateTimeImmutable('2026-12-11 00:00:00 UTC')));
        self::assertFalse($election->isPrimarySkipped());
        self::assertEquals(new DateTimeImmutable('2026-12-10 00:00:00 UTC'), $election->updatedAt());
        self::assertFalse($this->primaryElection(announced: false)->awaitsPrimary());
    }

    public function testTheDecisionsWaitForTheNextWrite(): void
    {
        $election = self::election();
        $created = Decision::byManager(DecisionKind::Created, 'boss', new DateTimeImmutable('2026-12-04 10:00:00 UTC'));
        $announced = Decision::byManager(DecisionKind::Announced, 'boss', new DateTimeImmutable('2026-12-04 11:00:00 UTC'));

        self::assertSame([], $election->pendingDecisions());

        $election->record($created);
        $election->record($announced);

        self::assertSame([$created, $announced], $election->pendingDecisions());

        $election->decisionsSaved();

        self::assertSame([], $election->pendingDecisions());
    }

    public function testTheRevisionIsRaisedByTheStore(): void
    {
        $election = self::election();
        $election->revisionSaved();
        $election->revisionSaved();

        self::assertSame(2, $election->revision());
    }

    public function testTheNextPhaseFollowsTheSchedule(): void
    {
        $election = self::election();

        self::assertNull($election->nextPhaseAt());
        self::assertFalse($election->isDueAt(new DateTimeImmutable('2030-01-01 UTC')));

        $election->announce(new DateTimeImmutable('2026-12-04 11:00:00 UTC'));

        self::assertEquals(new DateTimeImmutable('2026-12-05 00:00:00 UTC'), $election->nextPhaseAt());
        self::assertFalse($election->isDueAt(new DateTimeImmutable('2026-12-04 23:59:59 UTC')));
        self::assertTrue($election->isDueAt(new DateTimeImmutable('2026-12-05 00:00:00 UTC')));
        self::assertSame(ElectionPhase::Scheduled, $election->phase());
        self::assertEquals(new DateTimeImmutable('2026-12-04 11:00:00 UTC'), $election->updatedAt());
    }

    public function testEachPhaseMovesFromTheOneBefore(): void
    {
        $election = self::election();
        $at = new DateTimeImmutable('2026-12-05 00:00:00 UTC');

        self::assertThrown(ActionNotAllowed::class, 'An election moves to "nominations" from "scheduled", not from "draft".', static fn () => $election->openNominations($at));
        self::assertThrown(ActionNotAllowed::class, 'An election moves to "questionnaire" from "nominations", not from "draft".', static fn () => $election->closeNominations($at));
        self::assertThrown(ActionNotAllowed::class, 'An election moves to "voting" from "questionnaire", not from "draft".', static fn () => $election->openVoting('poll', $at));
        self::assertThrown(ActionNotAllowed::class, 'An election moves to "counting" from "questionnaire", not from "draft".', static fn () => $election->acclaim([], $at));
        self::assertThrown(ActionNotAllowed::class, 'An election moves to "counting" from "voting", not from "draft".', static fn () => $election->closeVoting($at));
        self::assertThrown(ActionNotAllowed::class, 'An election moves to "published" from "counting", not from "draft".', static fn () => $election->publish([], $at));
        self::assertNull($election->pollId());
        self::assertSame([], $election->elected());
        self::assertFalse($election->isAcclaimed());
        self::assertEquals(new DateTimeImmutable('2026-12-04 10:00:00 UTC'), $election->updatedAt());
    }

    public function testACancellationNeedsAReason(): void
    {
        $election = self::election();

        self::assertThrown(InvalidElection::class, null, static fn () => $election->cancel(' ', new DateTimeImmutable('2026-12-04 11:00:00 UTC')));
        self::assertSame(ElectionPhase::Draft, $election->phase());

        $election->cancel('Stopped.', new DateTimeImmutable('2026-12-04 11:00:00 UTC'));

        self::assertEquals(new DateTimeImmutable('2026-12-04 11:00:00 UTC'), $election->updatedAt());
    }

    public function testAPublishedElectionIsNotCancelled(): void
    {
        $election = self::election();
        $at = new DateTimeImmutable('2026-12-05 00:00:00 UTC');
        $election->announce($at);
        $election->openNominations($at);
        $election->closeNominations($at);
        $election->acclaim(['01JDRZ0000000000000000001A'], $at);
        $election->publish(['01JDRZ0000000000000000001A'], $at);

        self::assertThrown(ActionNotAllowed::class, 'An election that is over cannot be cancelled.', static fn () => $election->cancel('Late.', $at));
        self::assertNull($election->cancelReason());
    }

    public function testATouchMarksTheWriteOfACandidacy(): void
    {
        $election = self::election();
        $election->touch(new DateTimeImmutable('2026-12-06 00:00:00 UTC'));

        self::assertEquals(new DateTimeImmutable('2026-12-06 00:00:00 UTC'), $election->updatedAt());
    }

    public function testAnElectionPassesFromAnErasedMemberToTheStandIn(): void
    {
        $election = self::election();

        self::assertFalse($election->reassign('ann', 'ghost'));
        self::assertSame('boss', $election->createdBy());
        self::assertTrue($election->reassign('boss', 'ghost'));
        self::assertSame('ghost', $election->createdBy());
        self::assertThrown(InvalidElection::class, null, static fn (): bool => $election->reassign('ghost', 'g@st'));
    }

    public function testAnElectionIsRestoredAsKept(): void
    {
        $election = Election::restore(
            '01JDRZ0000000000000000000A',
            'forum',
            'Moderators',
            null,
            1,
            World::schedule(),
            [],
            false,
            'boss',
            new DateTimeImmutable('2026-12-04 10:00:00 UTC'),
            ElectionPhase::Cancelled,
            'poll-1',
            'poll-0',
            true,
            ['01JDRZ0000000000000000001A'],
            true,
            'Stopped.',
            new DateTimeImmutable('2026-12-04 12:00:00 UTC'),
            7,
        );

        self::assertSame(ElectionPhase::Cancelled, $election->phase());
        self::assertSame('poll-1', $election->pollId());
        self::assertSame('poll-0', $election->primaryPollId());
        self::assertTrue($election->isPrimarySkipped());
        self::assertSame('poll-0', $election->primaryPollId());
        self::assertTrue($election->isPrimarySkipped());
        self::assertSame(['01JDRZ0000000000000000001A'], $election->elected());
        self::assertTrue($election->isAcclaimed());
        self::assertSame('Stopped.', $election->cancelReason());
        self::assertEquals(new DateTimeImmutable('2026-12-04 12:00:00 UTC'), $election->updatedAt());
        self::assertSame(7, $election->revision());
    }

    private function primaryElection(bool $announced = true): Election
    {
        $election = new Election('01JDRZ0000000000000000000A', 'forum', 'Moderators', null, 2, World::schedule(primary: true), [], true, 'boss', new DateTimeImmutable('2026-12-04 10:00:00 UTC'));

        if ($announced) {
            $election->announce(new DateTimeImmutable('2026-12-04 11:00:00 UTC'));
            $election->openNominations(new DateTimeImmutable('2026-12-05 00:00:00 UTC'));
            $election->closeNominations(new DateTimeImmutable('2026-12-10 00:00:00 UTC'));
        }

        return $election;
    }

    private static function election(): Election
    {
        return new Election('01JDRZ0000000000000000000A', 'forum', 'Moderators', ' ', 1, World::schedule(), [], true, 'boss', new DateTimeImmutable('2026-12-04 10:00:00 UTC'));
    }
}
