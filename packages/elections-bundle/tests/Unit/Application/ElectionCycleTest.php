<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\ElectionsBundle\Application\ElectionCycle;
use Phil\ElectionsBundle\Application\ElectionPolls;
use Phil\ElectionsBundle\Domain\Enum\ElectionPhase;
use Phil\ElectionsBundle\Domain\Event\ElectionPhaseChanged;
use Phil\ElectionsBundle\Domain\Exception\ElectionChanged;
use Phil\ElectionsBundle\Domain\Exception\ElectionNotFound;
use Phil\ElectionsBundle\Domain\Model\Candidacy;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\ElectionsBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ElectionsBundle\Tests\Unit\Fixture\RacingRepository;
use Phil\ElectionsBundle\Tests\Unit\Fixture\World;
use Phil\Poll\BallotKind;
use Phil\PollBundle\Domain\Counting\MeekStv;
use Phil\PollBundle\Domain\Status\ResultsVisibility;
use Phil\PollBundle\Domain\ValueObject\PollOption;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ElectionCycle::class)]
final class ElectionCycleTest extends TestCase
{
    use AssertsThrown;

    public function testTheScheduleMovesAnAnnouncedElectionPhaseByPhase(): void
    {
        $world = new World();
        $election = $world->draft();
        $world->elections->announce('boss', $election->id());
        $world->events->clear();

        self::assertSame(ElectionPhase::Scheduled, $world->at('2026-12-04 23:59:59', $election->id())->phase());
        self::assertSame(ElectionPhase::Nominations, $world->at('2026-12-05 00:00:00', $election->id())->phase());
        self::assertSame(ElectionPhase::Nominations, $world->at('2026-12-09 23:59:59', $election->id())->phase());
        self::assertSame(ElectionPhase::Questionnaire, $world->at('2026-12-10 00:00:00', $election->id())->phase());
        self::assertSame(ElectionPhase::Questionnaire, $world->store->find($election->id())?->phase());
        self::assertEquals([
            new ElectionPhaseChanged($election->id(), 'scheduled', 'nominations'),
            new ElectionPhaseChanged($election->id(), 'nominations', 'questionnaire'),
        ], $world->events->of('Phil\ElectionsBundle'));
    }

    public function testADraftDoesNotMove(): void
    {
        $world = new World();
        $election = $world->draft();

        self::assertSame(ElectionPhase::Draft, $world->at('2026-12-20 00:00:00', $election->id())->phase());
        self::assertSame(0, $world->cycle->run());
    }

    public function testALateRunGoesThroughEveryPhaseDue(): void
    {
        $world = new World();
        $election = $world->draft();
        $world->elections->announce('boss', $election->id());

        $moved = $world->at('2026-12-11 00:00:00', $election->id());

        self::assertSame(ElectionPhase::Questionnaire, $moved->phase());
        self::assertSame(2, $moved->revision() - 1);
    }

    public function testTheBallotOpensWithTheCandidatesStandingInAnOrderDrawnByLot(): void
    {
        $world = new World();
        [$election, $candidacies] = $world->voting(['ann', 'bob', 'cat', 'dan', 'eve']);

        $pollId = $election->pollId();
        self::assertNotNull($pollId);
        self::assertSame(ElectionPhase::Voting, $election->phase());

        $poll = $world->polls->get($pollId);
        $ids = array_map(static fn (Candidacy $candidacy): string => $candidacy->id(), $candidacies);
        $options = array_map(static fn (PollOption $option): string => $option->id, $poll->options());

        self::assertEqualsCanonicalizing($ids, $options);
        self::assertNotSame($ids, $options);
        self::assertSame(['Ann', 'Bob', 'Cat', 'Dan', 'Eve'], array_map(static fn (string $id): string => (string) $poll->label($id), $ids));
        self::assertSame('Moderators 2027', $poll->question());
        self::assertSame(BallotKind::Ranked, $poll->rules()->kind);
        self::assertSame(1, $poll->rules()->minChoices);
        self::assertSame(5, $poll->rules()->maxChoices);
        self::assertSame(MeekStv::NAME, $poll->counting());
        self::assertSame(2, $poll->seats());
        self::assertTrue($poll->isAnonymous());
        self::assertSame(ResultsVisibility::Managers, $poll->resultsVisibility());
        self::assertEquals(ElectionPolls::reference($election->id()), $poll->subject());
        self::assertEquals(ElectionPolls::reference($election->id()), $poll->createdBy());
        self::assertEquals(new DateTimeImmutable('2026-12-15 18:00:00 UTC'), $poll->closesAt());
        self::assertTrue($poll->isOpenAt($world->clock->now()));
    }

    public function testTheLotDependsOnTheRandomizer(): void
    {
        $orders = [];

        foreach ([1, 2, 3, 4, 5, 6] as $seed) {
            $world = new World(seed: $seed);
            [$election] = $world->voting(['ann', 'bob', 'cat', 'dan', 'eve']);
            $orders[] = array_map(static fn (Candidacy $candidacy): string => $candidacy->name(), $world->pages->ballot($election->id()));
        }

        self::assertGreaterThan(1, \count(array_unique(array_map(implode(...), $orders))));
    }

    public function testAWithdrawnOrDisqualifiedCandidacyIsNotOnTheBallot(): void
    {
        $world = new World();
        $election = $world->nominating();
        $ann = $world->candidacies->stand('ann', $election->id(), 'Ann');
        $bob = $world->candidacies->stand('bob', $election->id(), 'Bob');
        $cat = $world->candidacies->stand('cat', $election->id(), 'Cat');
        $dan = $world->candidacies->stand('dan', $election->id(), 'Dan');
        $world->candidacies->withdraw('bob', $bob->id());
        $world->candidacies->disqualify('boss', $dan->id(), 'Not a member of the forum.');

        $election = $world->at('2026-12-12 00:00:00', $election->id());

        self::assertSame(ElectionPhase::Counting, $election->phase());
        self::assertTrue($election->isAcclaimed());
        self::assertSame([$ann->id(), $cat->id()], $election->elected());
        self::assertNull($election->pollId());
        self::assertSame([], $world->pollStore->ofSubject(ElectionPolls::reference($election->id())));
    }

    public function testNoCandidateLeavesAnAcclaimedElectionWithNobodyElected(): void
    {
        $world = new World();
        $election = $world->nominating();

        $election = $world->at('2026-12-12 00:00:00', $election->id());

        self::assertSame(ElectionPhase::Counting, $election->phase());
        self::assertTrue($election->isAcclaimed());
        self::assertSame([], $election->elected());
    }

    public function testOneCandidateMoreThanTheSeatsOpensABallot(): void
    {
        $world = new World();
        [$election] = $world->voting(['ann', 'bob', 'cat']);

        self::assertSame(ElectionPhase::Voting, $election->phase());
        self::assertFalse($election->isAcclaimed());
    }

    public function testTheBallotClosesAtTheEndOfTheSchedule(): void
    {
        $world = new World();
        [$election] = $world->voting();
        $world->events->clear();

        self::assertSame(ElectionPhase::Voting, $world->at('2026-12-15 17:59:59', $election->id())->phase());
        self::assertSame(ElectionPhase::Counting, $world->at('2026-12-15 18:00:00', $election->id())->phase());
        self::assertEquals([new ElectionPhaseChanged($election->id(), 'voting', 'counting')], $world->events->of('Phil\ElectionsBundle'));
        self::assertNull($world->at('2026-12-31 00:00:00', $election->id())->nextPhaseAt());
    }

    public function testABallotOpenedLateClosesInTheSameRun(): void
    {
        $world = new World();
        $election = $world->nominating();

        foreach (['ann', 'bob', 'cat'] as $member) {
            $world->candidacies->stand($member, $election->id(), ucfirst($member));
        }

        $election = $world->at('2026-12-16 00:00:00', $election->id());

        self::assertSame(ElectionPhase::Counting, $election->phase());
        self::assertNotNull($election->pollId());
    }

    public function testAnElectionChangedMeanwhileWritesNothingAndItsPollIsDeleted(): void
    {
        $store = new RacingRepository();
        $world = new World($store);
        $election = $world->nominating();

        foreach (['ann', 'bob', 'cat'] as $member) {
            $world->candidacies->stand($member, $election->id(), ucfirst($member));
        }

        $store->racing = static fn (Election $election): bool => ElectionPhase::Voting === $election->phase();
        $world->clock->modify('2026-12-12 00:00:00 UTC');

        self::assertThrown(ElectionChanged::class, null, static fn (): Election => $world->cycle->advance($election->id()));
        self::assertSame(ElectionPhase::Questionnaire, $store->find($election->id())?->phase());
        self::assertSame([], $world->pollStore->ofSubject(ElectionPolls::reference($election->id())));

        $store->racing = null;

        self::assertSame(ElectionPhase::Voting, $world->cycle->advance($election->id())->phase());
        self::assertCount(1, $world->polls->ofSubject(ElectionPolls::reference($election->id())));
    }

    public function testAPollDeletedMeanwhileIsNotAnError(): void
    {
        $store = new RacingRepository();
        $world = new World($store);
        $election = $world->nominating();

        foreach (['ann', 'bob', 'cat'] as $member) {
            $world->candidacies->stand($member, $election->id(), ucfirst($member));
        }

        $world->at('2026-12-10 00:00:00', $election->id());
        $store->racing = static function (Election $election) use ($world): bool {
            $world->polls->delete((string) $election->pollId(), ElectionPolls::reference($election->id()));

            return true;
        };
        $world->clock->modify('2026-12-12 00:00:00 UTC');

        self::assertThrown(ElectionChanged::class, null, static fn (): Election => $world->cycle->advance($election->id()));
        self::assertSame([], $world->pollStore->ofSubject(ElectionPolls::reference($election->id())));
    }

    public function testRunMovesTheElectionsDueAndLeavesThoseAnotherWorkerMoves(): void
    {
        $store = new RacingRepository();
        $world = new World($store);
        $first = $world->draft();
        $second = $world->draft();
        $third = $world->draft();

        foreach ([$first, $second, $third] as $election) {
            $world->elections->announce('boss', $election->id());
        }

        $store->racing = static fn (Election $election): bool => $election->id() === $second->id();
        $world->clock->modify('2026-12-05 00:00:00 UTC');

        self::assertSame(2, $world->cycle->run());
        self::assertSame(ElectionPhase::Nominations, $store->find($first->id())?->phase());
        self::assertSame(ElectionPhase::Scheduled, $store->find($second->id())?->phase());
        self::assertSame(ElectionPhase::Nominations, $store->find($third->id())?->phase());
    }

    public function testRunReadsAtMostTheLimitGiven(): void
    {
        $world = new World();

        for ($i = 0; $i < 3; ++$i) {
            $world->elections->announce('boss', $world->draft()->id());
        }

        $world->clock->modify('2026-12-05 00:00:00 UTC');

        self::assertSame(1, $world->cycle->run(1));
        self::assertSame(1, $world->cycle->run(0));
        self::assertSame(1, $world->cycle->run(-5));
        self::assertSame(0, $world->cycle->run(500));
    }

    public function testRunReadsAtMostTwoHundredElections(): void
    {
        $world = new World();

        for ($i = 0; $i <= ElectionCycle::MAX_RUN; ++$i) {
            $world->elections->announce('boss', $world->draft()->id());
        }

        $world->clock->modify('2026-12-05 00:00:00 UTC');

        self::assertSame(ElectionCycle::MAX_RUN, $world->cycle->run(1000));
        self::assertSame(1, $world->cycle->run());
    }

    public function testAnUnknownElection(): void
    {
        self::assertThrown(ElectionNotFound::class, null, static fn (): Election => new World()->cycle->advance('01JDRZ00000000000000000000'));
    }

    public function testAScheduleRunsWithoutADispatcher(): void
    {
        $world = new World(dispatch: false);
        $election = $world->draft();
        $world->elections->announce('boss', $election->id());

        self::assertSame(ElectionPhase::Nominations, $world->at('2026-12-05 00:00:00', $election->id())->phase());
        self::assertSame([], $world->events->of('Phil\\ElectionsBundle\\'));
    }

    public function testAnAcclamationIsSaved(): void
    {
        $world = new World();
        $election = $world->nominating();
        $world->candidacies->stand('ann', $election->id(), 'Ann');
        $world->at('2026-12-12 00:00:00', $election->id());

        $read = $world->store->find($election->id());

        self::assertSame(ElectionPhase::Counting, $read?->phase());
        self::assertTrue($read->isAcclaimed());
    }

    public function testRunLeavesAnElectionDeletedMeanwhile(): void
    {
        $store = new RacingRepository();
        $world = new World($store);
        $first = $world->draft();
        $second = $world->draft();

        foreach ([$first, $second] as $election) {
            $world->elections->announce('boss', $election->id());
        }

        $store->racing = static function (Election $election) use ($store, $second): bool {
            $gone = $store->find($second->id());

            if ($gone instanceof Election) {
                $store->remove($gone);
            }

            return false;
        };
        $world->clock->modify('2026-12-05 00:00:00 UTC');

        self::assertSame(1, $world->cycle->run());
        self::assertNull($store->find($second->id()));
    }

    public function testRunMovesFiftyElectionsByDefault(): void
    {
        $world = new World();

        for ($i = 0; $i < 51; ++$i) {
            $world->elections->announce('boss', $world->draft()->id());
        }

        $world->clock->modify('2026-12-05 00:00:00 UTC');

        self::assertSame(50, $world->cycle->run());
        self::assertSame(1, $world->cycle->run());
    }
}
