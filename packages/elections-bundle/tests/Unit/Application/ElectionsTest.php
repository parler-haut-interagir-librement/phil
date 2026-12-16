<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\ElectionsBundle\Application\ElectionDesk;
use Phil\ElectionsBundle\Application\ElectionPolls;
use Phil\ElectionsBundle\Application\Elections;
use Phil\ElectionsBundle\Domain\Enum\ElectionPhase;
use Phil\ElectionsBundle\Domain\Event\ElectionCancelled;
use Phil\ElectionsBundle\Domain\Event\ElectionCreated;
use Phil\ElectionsBundle\Domain\Event\ElectionDeleted;
use Phil\ElectionsBundle\Domain\Event\ElectionPhaseChanged;
use Phil\ElectionsBundle\Domain\Event\ElectionPublished;
use Phil\ElectionsBundle\Domain\Event\ElectionRevised;
use Phil\ElectionsBundle\Domain\Exception\ActionNotAllowed;
use Phil\ElectionsBundle\Domain\Exception\ElectionChanged;
use Phil\ElectionsBundle\Domain\Exception\ElectionNotFound;
use Phil\ElectionsBundle\Domain\Exception\InvalidElection;
use Phil\ElectionsBundle\Domain\Model\Candidacy;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\ElectionsBundle\Domain\ValueObject\Schedule;
use Phil\ElectionsBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ElectionsBundle\Tests\Unit\Fixture\RacingRepository;
use Phil\ElectionsBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Elections::class)]
#[CoversClass(ElectionDesk::class)]
#[CoversClass(ElectionCreated::class)]
#[CoversClass(ElectionRevised::class)]
#[CoversClass(ElectionPhaseChanged::class)]
#[CoversClass(ElectionCancelled::class)]
#[CoversClass(ElectionDeleted::class)]
#[CoversClass(ElectionPublished::class)]
#[CoversClass(ElectionChanged::class)]
#[CoversClass(ElectionNotFound::class)]
final class ElectionsTest extends TestCase
{
    use AssertsThrown;

    public function testAManagerCreatesADraft(): void
    {
        $world = new World();
        $election = $world->elections->create('mod', 'forum', ' Moderators 2027 ', 3, World::schedule(), 'Three seats.', ['Why?!'], false);

        self::assertSame(26, \strlen($election->id()));
        self::assertSame('forum', $election->scope());
        self::assertSame('Moderators 2027', $election->title());
        self::assertSame('Three seats.', $election->description());
        self::assertSame(3, $election->seats());
        self::assertSame(['Why?!'], $election->questions());
        self::assertFalse($election->isAnonymous());
        self::assertSame('mod', $election->createdBy());
        self::assertSame(ElectionPhase::Draft, $election->phase());
        self::assertEquals(new DateTimeImmutable('2026-12-04 10:00:00 UTC'), $election->createdAt());
        self::assertEquals($election, $world->store->find($election->id()));
        self::assertEquals([new ElectionCreated($election->id(), 'forum')], $world->events->of('Phil\ElectionsBundle'));
    }

    public function testAnElectionIsAnonymousWithoutAQuestionnaireByDefault(): void
    {
        $election = new World()->elections->create('boss', 'forum', 'Moderators', 1, World::schedule());

        self::assertTrue($election->isAnonymous());
        self::assertSame([], $election->questions());
        self::assertNull($election->description());
    }

    public function testOnlyAManagerOfTheScopeCreates(): void
    {
        $world = new World();

        self::assertThrown(ActionNotAllowed::class, 'Only a manager of the scope creates an election.', static fn (): Election => $world->elections->create('mod', 'help', 'Moderators', 1, World::schedule()));
        self::assertThrown(InvalidElection::class, null, static fn (): Election => $world->elections->create('boss', 'not a scope', 'Moderators', 1, World::schedule()));
        self::assertThrown(InvalidElection::class, null, static fn (): Election => $world->elections->create('a@b', 'forum', 'Moderators', 1, World::schedule()));
        self::assertSame([], $world->events->of('Phil\ElectionsBundle'));
    }

    public function testAManagerRevisesAndReschedulesBeforeTheNominations(): void
    {
        $world = new World();
        $election = $world->draft();
        $world->events->clear();
        $world->clock->modify('+1 hour');

        $revised = $world->elections->revise('mod', $election->id(), 'Moderators 2028', 3, 'Three seats.', ['Why?']);
        $schedule = World::schedule('2026-12-20 00:00:00 UTC');
        $rescheduled = $world->elections->reschedule('mod', $election->id(), $schedule);

        self::assertSame('Moderators 2028', $rescheduled->title());
        self::assertSame(3, $revised->seats());
        self::assertSame($schedule, $rescheduled->schedule());
        self::assertEquals(new DateTimeImmutable('2026-12-04 11:00:00 UTC'), $rescheduled->updatedAt());
        self::assertEquals($rescheduled, $world->store->find($election->id()));
        self::assertEquals([new ElectionRevised($election->id()), new ElectionRevised($election->id())], $world->events->of('Phil\ElectionsBundle'));

        $world->elections->revise('mod', $election->id(), 'Moderators 2028', 3);

        $read = $world->store->find($election->id());

        self::assertSame([], $read?->questions());
        self::assertNull($read->description());
    }

    public function testAManagerAnnounces(): void
    {
        $world = new World();
        $election = $world->draft();
        $world->events->clear();

        self::assertSame(ElectionPhase::Scheduled, $world->elections->announce('boss', $election->id())->phase());
        self::assertSame(ElectionPhase::Scheduled, $world->store->find($election->id())?->phase());
        self::assertEquals([new ElectionPhaseChanged($election->id(), 'draft', 'scheduled')], $world->events->of('Phil\ElectionsBundle'));
        self::assertThrown(ActionNotAllowed::class, null, static fn (): Election => $world->elections->announce('boss', $election->id()));
    }

    public function testNobodyElseManages(): void
    {
        $world = new World();
        $election = $world->draft();

        foreach (['ann', 'judge'] as $member) {
            self::assertThrown(ActionNotAllowed::class, 'Only a manager of the election who does not stand in it revises an election.', static fn (): Election => $world->elections->revise($member, $election->id(), 'Other', 1));
            self::assertThrown(ActionNotAllowed::class, 'Only a manager of the election who does not stand in it reschedules an election.', static fn (): Election => $world->elections->reschedule($member, $election->id(), World::schedule()));
            self::assertThrown(ActionNotAllowed::class, 'Only a manager of the election who does not stand in it announces an election.', static fn (): Election => $world->elections->announce($member, $election->id()));
            self::assertThrown(ActionNotAllowed::class, 'Only a manager of the election who does not stand in it cancels an election.', static fn (): Election => $world->elections->cancel($member, $election->id(), 'No.'));
            self::assertThrown(ActionNotAllowed::class, 'Only a manager of the election who does not stand in it deletes an election.', static fn () => $world->elections->delete($member, $election->id()));
        }

        self::assertThrown(ElectionNotFound::class, null, static fn (): Election => $world->elections->announce('boss', '01JDRZ00000000000000000000'));
        self::assertThrown(InvalidElection::class, null, static fn (): Election => $world->elections->announce('boss', 'nope'));
    }

    public function testAManagerWhoStandsNoLongerManages(): void
    {
        $world = new World();
        $election = $world->nominating();
        $world->candidacies->stand('mod', $election->id(), 'Mod');

        self::assertThrown(ActionNotAllowed::class, null, static fn (): Election => $world->elections->cancel('mod', $election->id(), 'Too few candidates.'));
        self::assertFalse($world->pages->manages('mod', $election->id()));
        self::assertTrue($world->pages->manages('boss', $election->id()));
    }

    public function testNothingIsRevisedOnceTheNominationsOpen(): void
    {
        $world = new World();
        $election = $world->nominating();

        self::assertThrown(ActionNotAllowed::class, 'An election is revised only before its nominations open.', static fn (): Election => $world->elections->revise('boss', $election->id(), 'Other', 1));
        self::assertThrown(ActionNotAllowed::class, 'An election is rescheduled only before its nominations open.', static fn (): Election => $world->elections->reschedule('boss', $election->id(), World::schedule()));
    }

    public function testAWriteRacingAnotherFails(): void
    {
        $store = new RacingRepository();
        $world = new World($store);
        $election = $world->draft();
        $store->racing = static fn (Election $election): bool => true;
        $world->events->clear();

        self::assertThrown(ElectionChanged::class, \sprintf('The election "%s" changed while it was being written; nothing was written.', $election->id()), static fn (): Election => $world->elections->announce('boss', $election->id()));
        self::assertSame(ElectionPhase::Draft, $store->find($election->id())?->phase());
        self::assertSame([], $world->events->of('Phil\ElectionsBundle'));
    }

    public function testAManagerCancelsAnElectionUnderWayAndItsBallotIsDeleted(): void
    {
        $world = new World();
        [$election] = $world->voting();
        $pollId = (string) $election->pollId();
        $world->ballots->vote('eve', $election->id(), [$world->pages->ballot($election->id())[0]->id()]);
        $world->events->clear();

        $cancelled = $world->elections->cancel('boss', $election->id(), 'A candidate was harassed.');

        self::assertSame(ElectionPhase::Cancelled, $cancelled->phase());
        self::assertSame('A candidate was harassed.', $cancelled->cancelReason());
        self::assertSame(ElectionPhase::Cancelled, $world->store->find($election->id())?->phase());
        self::assertNull($world->pollStore->get($pollId));
        self::assertSame(0, $world->voteStore->count($pollId));
        self::assertEquals([new ElectionCancelled($election->id())], $world->events->of('Phil\ElectionsBundle'));
        self::assertThrown(ActionNotAllowed::class, 'An election that is over cannot be cancelled.', static fn (): Election => $world->elections->cancel('boss', $election->id(), 'Again.'));
    }

    public function testCancellingADraftDeletesNoPoll(): void
    {
        $world = new World();
        $election = $world->draft();

        self::assertSame(ElectionPhase::Cancelled, $world->elections->cancel('boss', $election->id(), 'Not now.')->phase());
    }

    public function testAPollDeletedAlreadyIsNotAnError(): void
    {
        $world = new World();
        [$election] = $world->voting();
        $world->polls->delete((string) $election->pollId(), ElectionPolls::reference($election->id()));

        self::assertSame(ElectionPhase::Cancelled, $world->elections->cancel('boss', $election->id(), 'Lost.')->phase());
    }

    public function testAManagerDeletesADraftAnAnnouncedElectionOrOneThatIsOver(): void
    {
        $world = new World();
        $draft = $world->draft();
        $announced = $world->draft();
        $world->elections->announce('boss', $announced->id());
        [$voting, $candidacies] = $world->voting();
        $pollId = (string) $voting->pollId();
        $world->elections->cancel('boss', $voting->id(), 'Stopped.');
        $world->events->clear();

        foreach ([$draft, $announced, $voting] as $election) {
            $world->elections->delete('boss', $election->id());
            self::assertNull($world->store->find($election->id()));
        }

        self::assertNull($world->store->candidacy($candidacies[0]->id()));
        self::assertNull($world->pollStore->get($pollId));
        self::assertEquals([
            new ElectionDeleted($draft->id(), 'forum'),
            new ElectionDeleted($announced->id(), 'forum'),
            new ElectionDeleted($voting->id(), 'forum'),
        ], $world->events->of('Phil\ElectionsBundle'));
    }

    public function testDeletingAPublishedElectionDeletesItsBallot(): void
    {
        $world = new World();
        [$election] = $world->voting();
        $pollId = (string) $election->pollId();
        $world->at('2026-12-16 00:00:00', $election->id());
        $world->elections->publish('judge', $election->id());

        $world->elections->delete('boss', $election->id());

        self::assertNull($world->pollStore->get($pollId));
    }

    public function testAnElectionUnderWayIsCancelledBeforeItIsDeleted(): void
    {
        $world = new World();
        $election = $world->nominating();

        self::assertThrown(ActionNotAllowed::class, 'An election under way is cancelled before it is deleted.', static fn () => $world->elections->delete('boss', $election->id()));
        self::assertNotNull($world->store->find($election->id()));
    }

    public function testAScrutineerPublishesTheCountOfTheSingleTransferableVote(): void
    {
        $world = new World();
        [$election, [$ann, $bob, $cat, $dan]] = $world->voting();
        $ballots = [
            [$ann, $bob], [$ann, $bob], [$ann, $cat], [$ann], [$bob, $ann], [$bob], [$cat, $dan], [$dan, $cat], [$cat],
        ];

        foreach ($ballots as $i => $ranking) {
            $world->ballots->vote('voter-'.$i, $election->id(), array_map(static fn (Candidacy $candidacy): string => $candidacy->id(), $ranking));
        }

        $world->at('2026-12-15 18:00:00', $election->id());
        $world->events->clear();
        $world->clock->modify('+1 hour');

        $published = $world->elections->publish('judge', $election->id());

        self::assertSame(ElectionPhase::Published, $published->phase());
        self::assertSame([$ann->id(), $cat->id()], $published->elected());
        self::assertEquals(new DateTimeImmutable('2026-12-15 19:00:00 UTC'), $published->updatedAt());
        self::assertSame([$ann->id(), $cat->id()], $world->store->find($election->id())?->elected());
        self::assertEquals([new ElectionPublished($election->id(), [$ann->id(), $cat->id()])], $world->events->of('Phil\ElectionsBundle'));
    }

    public function testAnAcclaimedElectionIsPublishedWithoutACount(): void
    {
        $world = new World();
        $election = $world->nominating();
        $ann = $world->candidacies->stand('ann', $election->id(), 'Ann');
        $world->at('2026-12-12 00:00:00', $election->id());

        self::assertSame([$ann->id()], $world->elections->publish('judge', $election->id())->elected());
    }

    public function testOnlyAScrutineerWhoDidNotStandPublishesOnceTheBallotIsClosed(): void
    {
        $world = new World();
        [$election] = $world->voting();

        self::assertThrown(ActionNotAllowed::class, 'Only a scrutineer of the election who does not stand in it publishes its result.', static fn (): Election => $world->elections->publish('boss', $election->id()));
        self::assertThrown(ActionNotAllowed::class, 'The result of an election is published once its ballot is closed.', static fn (): Election => $world->elections->publish('judge', $election->id()));
        self::assertThrown(InvalidElection::class, null, static fn (): Election => $world->elections->publish('', $election->id()));
    }

    public function testAScrutineerWhoStoodDoesNotPublish(): void
    {
        $world = new World();
        $election = $world->nominating();
        $world->candidacies->stand('judge', $election->id(), 'Judge');
        $world->at('2026-12-12 00:00:00', $election->id());

        self::assertThrown(ActionNotAllowed::class, null, static fn (): Election => $world->elections->publish('judge', $election->id()));
    }

    public function testAScheduleOutOfOrderIsRefused(): void
    {
        self::assertThrown(InvalidElection::class, null, static fn (): Election => new World()->elections->create('boss', 'forum', 'Moderators', 1, Schedule::of(
            new DateTimeImmutable('2026-12-05'),
            new DateTimeImmutable('2026-12-04'),
            new DateTimeImmutable('2026-12-12'),
            new DateTimeImmutable('2026-12-15'),
        )));
    }

    public function testAnElectionRunsWithoutADispatcher(): void
    {
        $world = new World(dispatch: false);
        $election = $world->draft();
        $world->elections->revise('boss', $election->id(), 'Moderators 2028', 1);
        $world->elections->reschedule('boss', $election->id(), World::schedule('2026-12-16 18:00:00 UTC'));
        $world->elections->announce('boss', $election->id());
        $world->at('2026-12-12 00:00:00', $election->id());

        self::assertTrue($world->pages->maySeeCount($world->desk->election($election->id()), 'judge'));
        self::assertSame(ElectionPhase::Published, $world->elections->publish('judge', $election->id())->phase());

        $cancelled = $world->draft();
        $world->elections->announce('boss', $cancelled->id());
        $world->elections->cancel('boss', $cancelled->id(), 'Postponed.');
        $world->elections->delete('boss', $cancelled->id());

        self::assertSame([], $world->events->of('Phil\\ElectionsBundle\\'));
    }
}
