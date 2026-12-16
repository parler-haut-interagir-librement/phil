<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\ElectionsBundle\Application\Ballots;
use Phil\ElectionsBundle\Application\ElectionCycle;
use Phil\ElectionsBundle\Application\ElectionPages;
use Phil\ElectionsBundle\Application\ElectionPolls;
use Phil\ElectionsBundle\Application\Elections;
use Phil\ElectionsBundle\Domain\Enum\CandidacyState;
use Phil\ElectionsBundle\Domain\Enum\DecisionKind;
use Phil\ElectionsBundle\Domain\Enum\ElectionPhase;
use Phil\ElectionsBundle\Domain\Event\ElectionPhaseChanged;
use Phil\ElectionsBundle\Domain\Exception\ActionNotAllowed;
use Phil\ElectionsBundle\Domain\Exception\ElectionChanged;
use Phil\ElectionsBundle\Domain\Model\Candidacy;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\ElectionsBundle\Domain\ValueObject\Decision;
use Phil\ElectionsBundle\Infrastructure\Poll\ElectionPollPolicy;
use Phil\ElectionsBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ElectionsBundle\Tests\Unit\Fixture\RacingRepository;
use Phil\ElectionsBundle\Tests\Unit\Fixture\World;
use Phil\Poll\Ballot;
use Phil\Poll\BallotKind;
use Phil\Poll\Counting\ChoiceCount;
use Phil\Poll\Result;
use Phil\PollBundle\Application\DefaultPollPolicy;
use Phil\PollBundle\Domain\Counting\MeekStv;
use Phil\PollBundle\Domain\Status\ResultsVisibility;
use Phil\PollBundle\Domain\ValueObject\PollOption;
use Phil\Resource\ResourceReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ElectionCycle::class)]
#[CoversClass(Ballots::class)]
#[CoversClass(ElectionPages::class)]
#[CoversClass(Elections::class)]
#[CoversClass(ElectionPollPolicy::class)]
final class PrimaryTest extends TestCase
{
    use AssertsThrown;

    public function testThePrimaryOpensWithTheCandidatesStandingInAnOrderDrawnByLot(): void
    {
        $world = new World();
        $election = $world->nominating(primary: true);
        $candidacies = [];

        foreach (['ann', 'bob', 'cat', 'dan', 'eve'] as $member) {
            $candidacies[] = $world->candidacies->stand($member, $election->id(), ucfirst($member));
        }

        self::assertSame(ElectionPhase::Questionnaire, $world->at('2026-12-10 23:59:59', $election->id())->phase());

        $world->events->clear();

        $election = $world->at('2026-12-11 00:00:00', $election->id());
        $pollId = $election->primaryPollId();

        self::assertSame(ElectionPhase::Primary, $election->phase());
        self::assertNotNull($pollId);
        self::assertNull($election->pollId());
        self::assertEquals([new ElectionPhaseChanged($election->id(), 'questionnaire', 'primary')], $world->events->of('Phil\ElectionsBundle'));

        $poll = $world->polls->get($pollId);
        $ids = array_map(static fn (Candidacy $candidacy): string => $candidacy->id(), $candidacies);
        $options = array_map(static fn (PollOption $option): string => $option->id, $poll->options());

        self::assertEqualsCanonicalizing($ids, $options);
        self::assertNotSame($ids, $options);
        self::assertSame($options, array_map(static fn (Candidacy $candidacy): string => $candidacy->id(), $world->pages->ballot($election->id())));
        self::assertSame('Moderators 2027', $poll->question());
        self::assertSame(BallotKind::Multiple, $poll->rules()->kind);
        self::assertSame(1, $poll->rules()->minChoices);
        self::assertSame(5, $poll->rules()->maxChoices);
        self::assertSame(ChoiceCount::NAME, $poll->counting());
        self::assertTrue($poll->isAnonymous());
        self::assertSame(ResultsVisibility::Managers, $poll->resultsVisibility());
        self::assertEquals(ElectionPolls::reference($election->id()), $poll->subject());
        self::assertEquals(ElectionPolls::reference($election->id()), $poll->createdBy());
        self::assertEquals(new DateTimeImmutable('2026-12-12 00:00:00 UTC'), $poll->closesAt());
        self::assertEquals(new DateTimeImmutable('2026-12-12 00:00:00 UTC'), $election->nextPhaseAt());
    }

    public function testAPrimaryOfANamedElectionIsNamedToo(): void
    {
        $world = new World();
        [$election] = $world->primary(anonymous: false);

        self::assertFalse($world->polls->get((string) $election->primaryPollId())->isAnonymous());
    }

    public function testTheFinalistsApprovedMostGoOnTheBallotAndTheOthersAreEliminated(): void
    {
        $world = new World();
        [$election, [$ann, $bob, $cat, $dan]] = $world->primary();

        $world->ballots->vote('v1', $election->id(), [$ann->id(), $bob->id()]);
        $world->ballots->vote('v2', $election->id(), [$ann->id(), $cat->id()]);
        $world->ballots->vote('v3', $election->id(), [$ann->id(), $bob->id(), $dan->id()]);
        $world->ballots->vote('v4', $election->id(), [$bob->id(), $cat->id()]);
        $world->events->clear();

        $election = $world->at('2026-12-12 00:00:00', $election->id());

        self::assertSame(ElectionPhase::Voting, $election->phase());
        self::assertEquals([new ElectionPhaseChanged($election->id(), 'primary', 'voting')], $world->events->of('Phil\ElectionsBundle'));
        self::assertSame(
            ['standing', 'standing', 'standing', 'eliminated', 'eliminated'],
            array_map(static fn (Candidacy $candidacy): string => $candidacy->state()->value, $world->pages->candidacies($election->id(), null)),
        );

        $poll = $world->polls->get((string) $election->pollId());

        self::assertEqualsCanonicalizing([$ann->id(), $bob->id(), $cat->id()], array_map(static fn (PollOption $option): string => $option->id, $poll->options()));
        self::assertSame(BallotKind::Ranked, $poll->rules()->kind);
        self::assertSame(MeekStv::NAME, $poll->counting());
        self::assertSame(2, $poll->seats());
        self::assertSame($election->pollId(), $election->currentPollId());
        self::assertSame(0, $world->ballots->turnout($election->id()));
    }

    public function testEveryCandidateTiedForTheLastPlaceIsKept(): void
    {
        $world = new World();
        [$election, [$ann, $bob, $cat, $dan]] = $world->primary();

        $world->ballots->vote('v1', $election->id(), [$ann->id(), $bob->id()]);
        $world->ballots->vote('v2', $election->id(), [$ann->id(), $cat->id()]);
        $world->ballots->vote('v3', $election->id(), [$ann->id(), $bob->id(), $dan->id()]);
        $world->ballots->vote('v4', $election->id(), [$bob->id()]);

        $election = $world->at('2026-12-12 00:00:00', $election->id());

        self::assertCount(4, $world->polls->get((string) $election->pollId())->options());
        self::assertSame(
            [CandidacyState::Standing, CandidacyState::Standing, CandidacyState::Standing, CandidacyState::Standing, CandidacyState::Eliminated],
            array_map(static fn (Candidacy $candidacy): CandidacyState => $candidacy->state(), $world->pages->candidacies($election->id(), null)),
        );
    }

    public function testAPrimaryWithoutABallotKeepsEveryone(): void
    {
        $world = new World();
        [$election] = $world->primary();

        $election = $world->at('2026-12-12 00:00:00', $election->id());

        self::assertCount(5, $world->polls->get((string) $election->pollId())->options());
    }

    public function testAPrimaryIsSkippedWhenNoMoreCandidatesStandThanItKeeps(): void
    {
        $world = new World();
        $election = $world->nominating(primary: true);

        $world->candidacies->stand('ann', $election->id(), 'Ann');
        $world->candidacies->stand('bob', $election->id(), 'Bob');

        $cat = $world->candidacies->stand('cat', $election->id(), 'Cat');

        $world->at('2026-12-10 00:00:00', $election->id());
        $world->events->clear();

        $election = $world->at('2026-12-11 00:00:00', $election->id());

        self::assertSame(ElectionPhase::Questionnaire, $election->phase());
        self::assertTrue($election->isPrimarySkipped());
        self::assertNull($election->primaryPollId());
        self::assertSame([], $world->pages->ballot($election->id()));
        self::assertSame([], $world->events->of('Phil\ElectionsBundle'));
        self::assertTrue($world->store->find($election->id())?->isPrimarySkipped());
        self::assertSame([], $world->pollStore->ofSubject(ElectionPolls::reference($election->id())));
        self::assertNull($world->pages->primaryCount($election->id(), null));

        $world->candidacies->withdraw('cat', $cat->id());
        $election = $world->at('2026-12-12 00:00:00', $election->id());

        self::assertSame(ElectionPhase::Counting, $election->phase());
        self::assertTrue($election->isAcclaimed());
    }

    public function testASkippedPrimaryAndTheBallotOpenInTheSameLateRun(): void
    {
        $world = new World();
        $election = $world->nominating(primary: true);

        foreach (['ann', 'bob', 'cat'] as $member) {
            $world->candidacies->stand($member, $election->id(), ucfirst($member));
        }

        $election = $world->at('2026-12-12 00:00:00', $election->id());

        self::assertSame(ElectionPhase::Voting, $election->phase());
        self::assertTrue($election->isPrimarySkipped());
        self::assertCount(3, $world->polls->get((string) $election->pollId())->options());
    }

    public function testMembersApproveChangeAndWithdrawInThePrimary(): void
    {
        $world = new World();
        [$election, [$ann, $bob]] = $world->primary(anonymous: false);
        $pollId = (string) $election->primaryPollId();

        self::assertSame($pollId, $election->currentPollId());
        self::assertFalse($world->ballots->hasVoted('v1', $election->id()));

        $world->ballots->vote('v1', $election->id(), [$bob->id(), $ann->id()]);

        self::assertTrue($world->ballots->hasVoted('v1', $election->id()));
        self::assertSame(1, $world->ballots->turnout($election->id()));
        self::assertEquals(Ballot::of([$bob->id(), $ann->id()]), $world->polls->ballotOf($pollId, ResourceReference::of('member', 'v1')));

        $world->ballots->change('v1', $election->id(), [$ann->id()]);

        self::assertEquals(Ballot::of([$ann->id()]), $world->polls->ballotOf($pollId, ResourceReference::of('member', 'v1')));

        $world->ballots->withdraw('v1', $election->id());

        self::assertSame(0, $world->ballots->turnout($election->id()));
    }

    public function testTheCandidaciesStayAsTheyAreOnceThePrimaryOpens(): void
    {
        $world = new World();
        [$election, [$ann]] = $world->primary();

        self::assertThrown(ActionNotAllowed::class, 'A candidacy is changed only until the primary or the ballot opens.', static fn (): Candidacy => $world->candidacies->withdraw('ann', $ann->id()));
        self::assertThrown(ActionNotAllowed::class, 'A candidacy is disqualified only until the primary or the ballot opens.', static fn (): Candidacy => $world->candidacies->disqualify('boss', $ann->id(), 'Late.'));
        self::assertSame(ElectionPhase::Primary, $election->phase());
    }

    public function testTheCountOfThePrimaryIsSeenOnceItCloses(): void
    {
        $world = new World();
        [$election, [$ann, $bob]] = $world->primary();
        $world->ballots->vote('v1', $election->id(), [$ann->id(), $bob->id()]);
        $world->ballots->vote('v2', $election->id(), [$ann->id()]);

        self::assertThrown(ActionNotAllowed::class, 'The count of the primary is seen once the primary closes.', static fn (): ?Result => $world->pages->primaryCount($election->id(), 'judge'));

        $world->at('2026-12-12 00:00:00', $election->id());
        $count = $world->pages->primaryCount($election->id(), null);

        self::assertNotNull($count);
        self::assertSame(2, $count->ballots);
        self::assertSame(2, $count->standingOf($ann->id())?->score);
        self::assertSame(1, $count->standingOf($bob->id())?->score);
        self::assertSame(2, $count->standingOf($bob->id())->place);

        $world->at('2026-12-15 18:00:00', $election->id());

        self::assertNotNull($world->pages->primaryCount($election->id(), 'ann'));

        $world->elections->publish('judge', $election->id());

        self::assertNotNull($world->pages->primaryCount($election->id(), null));
    }

    public function testACancelledElectionLosesItsPrimary(): void
    {
        $world = new World();
        [$election] = $world->primary();

        $world->elections->cancel('boss', $election->id(), 'Postponed.');

        self::assertSame([], $world->pollStore->ofSubject(ElectionPolls::reference($election->id())));
        self::assertThrown(ActionNotAllowed::class, 'The count of the primary is seen once the primary closes.', static fn (): ?Result => $world->pages->primaryCount($election->id(), null));
    }

    public function testDeletingAnElectionDeletesItsPrimaryAndItsBallot(): void
    {
        $world = new World();
        [$election] = $world->primary();
        $world->at('2026-12-16 00:00:00', $election->id());
        $world->elections->publish('judge', $election->id());

        self::assertCount(2, $world->pollStore->ofSubject(ElectionPolls::reference($election->id())));

        $world->elections->delete('boss', $election->id());

        self::assertSame([], $world->pollStore->ofSubject(ElectionPolls::reference($election->id())));
    }

    public function testAMemberVotesInThePrimaryOnlyWhileItIsOpen(): void
    {
        $world = new World();
        [$election] = $world->primary();
        $primary = $world->polls->get((string) $election->primaryPollId());
        $policy = new ElectionPollPolicy(new DefaultPollPolicy(), $world->desk);

        self::assertTrue($policy->mayVote($primary, ResourceReference::of('member', 'v1')));

        $election = $world->at('2026-12-12 00:00:00', $election->id());

        self::assertFalse($policy->mayVote($primary, ResourceReference::of('member', 'v1')));
        self::assertTrue($policy->mayVote($world->polls->get((string) $election->pollId()), ResourceReference::of('member', 'v1')));
    }

    public function testAPrimaryRacingAnotherWriteIsDeleted(): void
    {
        $store = new RacingRepository();
        $world = new World($store);
        $election = $world->nominating(primary: true);

        foreach (['ann', 'bob', 'cat', 'dan'] as $member) {
            $world->candidacies->stand($member, $election->id(), ucfirst($member));
        }

        $store->racing = static fn (Election $election): bool => ElectionPhase::Primary === $election->phase();
        $world->clock->modify('2026-12-11 00:00:00 UTC');

        self::assertThrown(ElectionChanged::class, null, static fn (): Election => $world->cycle->advance($election->id()));
        self::assertSame(ElectionPhase::Questionnaire, $store->find($election->id())?->phase());
        self::assertSame([], $world->pollStore->ofSubject(ElectionPolls::reference($election->id())));
        self::assertNotContains(DecisionKind::PrimaryOpened, array_map(static fn (Decision $decision): DecisionKind => $decision->kind, $store->decisions($election->id())));

        $store->racing = null;

        self::assertSame(ElectionPhase::Primary, $world->cycle->advance($election->id())->phase());
    }

    public function testASkippedPrimaryRacingAnotherWriteIsNotSkipped(): void
    {
        $store = new RacingRepository();
        $world = new World($store);
        $election = $world->nominating(primary: true);
        $world->at('2026-12-10 00:00:00', $election->id());

        $store->racing = static fn (Election $election): bool => $election->isPrimarySkipped();
        $world->clock->modify('2026-12-11 00:00:00 UTC');

        self::assertThrown(ElectionChanged::class, null, static fn (): Election => $world->cycle->advance($election->id()));
        self::assertFalse($store->find($election->id())?->isPrimarySkipped());
    }

    public function testTheEliminationsAreWrittenWithTheBallotOrNotAtAll(): void
    {
        $store = new RacingRepository();
        $world = new World($store);
        [$election, [$ann, $bob, $cat]] = $world->primary();
        $world->ballots->vote('v1', $election->id(), [$ann->id(), $bob->id(), $cat->id()]);

        $store->racing = static fn (Election $election): bool => ElectionPhase::Voting === $election->phase();
        $world->clock->modify('2026-12-12 00:00:00 UTC');

        self::assertThrown(ElectionChanged::class, null, static fn (): Election => $world->cycle->advance($election->id()));
        self::assertSame(ElectionPhase::Primary, $store->find($election->id())?->phase());
        self::assertSame(
            [true, true, true, true, true],
            array_map(static fn (Candidacy $candidacy): bool => $candidacy->isStanding(), $store->candidacies($election->id())),
        );
        self::assertCount(1, $world->pollStore->ofSubject(ElectionPolls::reference($election->id())));

        $store->racing = null;
        $election = $world->cycle->advance($election->id());

        self::assertSame(ElectionPhase::Voting, $election->phase());
        self::assertCount(3, $world->polls->get((string) $election->pollId())->options());
    }
}
