<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\ElectionsBundle\Application\Candidacies;
use Phil\ElectionsBundle\Application\Contract\ElectionPolicyInterface;
use Phil\ElectionsBundle\Application\ElectionDesk;
use Phil\ElectionsBundle\Domain\Enum\CandidacyState;
use Phil\ElectionsBundle\Domain\Event\CandidacyDisqualified;
use Phil\ElectionsBundle\Domain\Event\CandidacyRevised;
use Phil\ElectionsBundle\Domain\Event\CandidacySubmitted;
use Phil\ElectionsBundle\Domain\Event\CandidacyWithdrawn;
use Phil\ElectionsBundle\Domain\Exception\ActionNotAllowed;
use Phil\ElectionsBundle\Domain\Exception\CandidacyNotFound;
use Phil\ElectionsBundle\Domain\Exception\ElectionChanged;
use Phil\ElectionsBundle\Domain\Exception\InvalidElection;
use Phil\ElectionsBundle\Domain\Model\Candidacy;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\ElectionsBundle\Infrastructure\Memory\InMemoryElectionRepository;
use Phil\ElectionsBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ElectionsBundle\Tests\Unit\Fixture\RacingRepository;
use Phil\ElectionsBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Candidacies::class)]
#[CoversClass(CandidacySubmitted::class)]
#[CoversClass(CandidacyRevised::class)]
#[CoversClass(CandidacyWithdrawn::class)]
#[CoversClass(CandidacyDisqualified::class)]
#[CoversClass(CandidacyNotFound::class)]
final class CandidaciesTest extends TestCase
{
    use AssertsThrown;

    public function testAMemberStandsWhileTheNominationsAreOpen(): void
    {
        $world = new World();
        $election = $world->nominating();
        $revision = $election->revision();
        $world->events->clear();

        $candidacy = $world->candidacies->stand('ann', $election->id(), ' Ann ', 'Five years on the help forum.');

        self::assertSame(26, \strlen($candidacy->id()));
        self::assertSame($election->id(), $candidacy->electionId());
        self::assertSame('ann', $candidacy->member());
        self::assertSame('Ann', $candidacy->name());
        self::assertSame('Five years on the help forum.', $candidacy->statement());
        self::assertSame(CandidacyState::Standing, $candidacy->state());
        self::assertEquals(new DateTimeImmutable('2026-12-05 00:00:00 UTC'), $candidacy->createdAt());
        self::assertEquals($candidacy, $world->store->candidacy($candidacy->id()));
        self::assertSame($revision + 1, $world->store->find($election->id())?->revision());
        self::assertEquals([new CandidacySubmitted($election->id(), $candidacy->id())], $world->events->of('Phil\ElectionsBundle'));
        self::assertNull($world->candidacies->stand('bob', $election->id(), 'Bob')->statement());
    }

    public function testAMemberStandsOnlyWhileTheNominationsAreOpen(): void
    {
        $world = new World();
        $election = $world->draft();

        self::assertThrown(ActionNotAllowed::class, 'A member stands while the nominations are open.', static fn (): Candidacy => $world->candidacies->stand('ann', $election->id(), 'Ann'));

        $world->elections->announce('boss', $election->id());
        self::assertThrown(ActionNotAllowed::class, null, static fn (): Candidacy => $world->candidacies->stand('ann', $election->id(), 'Ann'));

        $world->at('2026-12-10 00:00:00', $election->id());
        self::assertThrown(ActionNotAllowed::class, null, static fn (): Candidacy => $world->candidacies->stand('ann', $election->id(), 'Ann'));
    }

    public function testAMemberStandsOnce(): void
    {
        $world = new World();
        $election = $world->nominating();
        $candidacy = $world->candidacies->stand('ann', $election->id(), 'Ann');
        $world->candidacies->withdraw('ann', $candidacy->id());

        self::assertThrown(ActionNotAllowed::class, 'A member stands once in an election.', static fn (): Candidacy => $world->candidacies->stand('ann', $election->id(), 'Ann'));
    }

    public function testThePolicyDecidesWhoStands(): void
    {
        $policy = new class implements ElectionPolicyInterface {
            public function mayManage(string $member, string $scope): bool
            {
                return 'boss' === $member;
            }

            public function mayStand(string $member, Election $election): bool
            {
                return 'ann' === $member;
            }

            public function mayVote(string $member, Election $election): bool
            {
                return true;
            }

            public function mayScrutinize(string $member, Election $election): bool
            {
                return false;
            }
        };
        $store = new InMemoryElectionRepository();
        $world = new World($store);
        $election = $world->nominating();
        $candidacies = new Candidacies(new ElectionDesk($store, $policy), new MockClock('2026-12-06 00:00:00 UTC'));

        self::assertSame('Ann', $candidacies->stand('ann', $election->id(), 'Ann')->name());
        self::assertThrown(ActionNotAllowed::class, 'You may not stand in this election.', static fn (): Candidacy => $candidacies->stand('bob', $election->id(), 'Bob'));
    }

    public function testAnElectionHoldsItsMostCandidacies(): void
    {
        $world = new World(maxCandidacies: 2);
        $election = $world->nominating();
        $world->candidacies->stand('ann', $election->id(), 'Ann');
        $bob = $world->candidacies->stand('bob', $election->id(), 'Bob');
        $world->candidacies->withdraw('bob', $bob->id());

        self::assertThrown(ActionNotAllowed::class, 'An election holds at most 2 candidacies.', static fn (): Candidacy => $world->candidacies->stand('cat', $election->id(), 'Cat'));
    }

    public function testAnElectionHoldsAHundredCandidaciesByDefault(): void
    {
        $world = new World();
        $election = $world->nominating();
        $candidacies = new Candidacies($world->desk, $world->clock);

        foreach (range(1, 100) as $i) {
            $candidacies->stand('member-'.$i, $election->id(), 'Member '.$i);
        }

        self::assertThrown(ActionNotAllowed::class, 'An election holds at most 100 candidacies.', static fn (): Candidacy => $candidacies->stand('member-101', $election->id(), 'Member 101'));
    }

    public function testACandidacyRacingTheOpeningOfTheBallotIsRefused(): void
    {
        $store = new RacingRepository();
        $world = new World($store);
        $election = $world->nominating();
        $ann = $world->candidacies->stand('ann', $election->id(), 'Ann');
        $store->racing = static fn (Election $election): bool => true;
        $world->events->clear();

        self::assertThrown(ElectionChanged::class, null, static fn (): Candidacy => $world->candidacies->stand('bob', $election->id(), 'Bob'));
        self::assertNull($store->candidacyOf($election->id(), 'bob'));
        self::assertThrown(ElectionChanged::class, null, static fn (): Candidacy => $world->candidacies->withdraw('ann', $ann->id()));
        self::assertTrue($store->candidacy($ann->id())?->isStanding());
        self::assertSame([], $world->events->of('Phil\ElectionsBundle'));
    }

    public function testACandidateRevisesAndAnswersUntilTheBallotOpens(): void
    {
        $world = new World();
        $election = $world->nominating();
        $candidacy = $world->candidacies->stand('ann', $election->id(), 'Ann');
        $world->at('2026-12-10 00:00:00', $election->id());
        $world->events->clear();
        $world->clock->modify('+1 hour');

        $world->candidacies->revise('ann', $candidacy->id(), 'Ann Example', 'Now with a statement.');

        $answered = $world->candidacies->answer('ann', $candidacy->id(), [1 => 'Ten hours.', 0 => 'To help.']);

        self::assertSame('Ann Example', $answered->name());
        self::assertSame([0 => 'To help.', 1 => 'Ten hours.'], $answered->answers());
        self::assertEquals(new DateTimeImmutable('2026-12-10 01:00:00 UTC'), $answered->updatedAt());
        self::assertEquals($answered, $world->store->candidacy($candidacy->id()));
        self::assertEquals([
            new CandidacyRevised($election->id(), $candidacy->id()),
            new CandidacyRevised($election->id(), $candidacy->id()),
        ], $world->events->of('Phil\ElectionsBundle'));

        self::assertThrown(InvalidElection::class, 'An answer is a text given by the position of its question, from 0 to 1.', static fn (): Candidacy => $world->candidacies->answer('ann', $candidacy->id(), [2 => 'Too far.']));

        $world->at('2026-12-12 00:00:00', $election->id());

        self::assertThrown(ActionNotAllowed::class, 'A candidacy is changed only until the primary or the ballot opens.', static fn (): Candidacy => $world->candidacies->revise('ann', $candidacy->id(), 'Ann'));
        self::assertThrown(ActionNotAllowed::class, 'A candidacy is changed only until the primary or the ballot opens.', static fn (): Candidacy => $world->candidacies->answer('ann', $candidacy->id(), []));
        self::assertThrown(ActionNotAllowed::class, 'A candidacy is changed only until the primary or the ballot opens.', static fn (): Candidacy => $world->candidacies->withdraw('ann', $candidacy->id()));
        self::assertThrown(ActionNotAllowed::class, 'A candidacy is disqualified only until the primary or the ballot opens.', static fn (): Candidacy => $world->candidacies->disqualify('boss', $candidacy->id(), 'Late.'));
    }

    public function testOnlyItsCandidateChangesACandidacy(): void
    {
        $world = new World();
        $election = $world->nominating();
        $candidacy = $world->candidacies->stand('ann', $election->id(), 'Ann');

        self::assertThrown(ActionNotAllowed::class, 'Only its candidate revises a candidacy.', static fn (): Candidacy => $world->candidacies->revise('boss', $candidacy->id(), 'Boss'));
        self::assertThrown(ActionNotAllowed::class, 'Only its candidate answers a candidacy.', static fn (): Candidacy => $world->candidacies->answer('boss', $candidacy->id(), []));
        self::assertThrown(ActionNotAllowed::class, 'Only its candidate withdraws a candidacy.', static fn (): Candidacy => $world->candidacies->withdraw('boss', $candidacy->id()));
        self::assertThrown(CandidacyNotFound::class, 'No candidacy has the identifier "01JDRZ00000000000000000000".', static fn (): Candidacy => $world->candidacies->withdraw('ann', '01JDRZ00000000000000000000'));
        self::assertThrown(InvalidElection::class, null, static fn (): Candidacy => $world->candidacies->withdraw('', $candidacy->id()));
    }

    public function testACandidateWithdraws(): void
    {
        $world = new World();
        $election = $world->nominating();
        $candidacy = $world->candidacies->stand('ann', $election->id(), 'Ann');
        $world->events->clear();

        self::assertSame(CandidacyState::Withdrawn, $world->candidacies->withdraw('ann', $candidacy->id())->state());
        self::assertSame(CandidacyState::Withdrawn, $world->store->candidacy($candidacy->id())?->state());
        self::assertEquals([new CandidacyWithdrawn($election->id(), $candidacy->id())], $world->events->of('Phil\ElectionsBundle'));
        self::assertThrown(ActionNotAllowed::class, 'A candidacy that no longer stands cannot be withdrawn.', static fn (): Candidacy => $world->candidacies->withdraw('ann', $candidacy->id()));
    }

    public function testAManagerDisqualifiesWithAPublicReason(): void
    {
        $world = new World();
        $election = $world->nominating();
        $candidacy = $world->candidacies->stand('ann', $election->id(), 'Ann');
        $world->events->clear();

        self::assertThrown(ActionNotAllowed::class, 'Only a manager of the election who does not stand in it disqualifies a candidacy.', static fn (): Candidacy => $world->candidacies->disqualify('judge', $candidacy->id(), 'No.'));

        $disqualified = $world->candidacies->disqualify('mod', $candidacy->id(), 'Suspended last month.');

        self::assertSame(CandidacyState::Disqualified, $disqualified->state());
        self::assertSame('Suspended last month.', $world->store->candidacy($candidacy->id())?->reason());
        self::assertEquals([new CandidacyDisqualified($election->id(), $candidacy->id())], $world->events->of('Phil\ElectionsBundle'));
        self::assertThrown(InvalidElection::class, null, static fn (): Candidacy => $world->candidacies->disqualify('', $candidacy->id(), 'No.'));
    }

    public function testACandidacyRunsWithoutADispatcher(): void
    {
        $world = new World(dispatch: false);
        $election = $world->nominating();
        $ann = $world->candidacies->stand('ann', $election->id(), 'Ann');
        $world->candidacies->revise('ann', $ann->id(), 'Ann B.');
        $world->candidacies->answer('ann', $ann->id(), [0 => 'To help.']);
        $world->candidacies->withdraw('ann', $ann->id());

        $bob = $world->candidacies->stand('bob', $election->id(), 'Bob');
        $world->candidacies->disqualify('boss', $bob->id(), 'Suspended.');

        self::assertSame([], $world->events->of('Phil\\ElectionsBundle\\'));
        self::assertSame(CandidacyState::Disqualified, $world->store->candidacy($bob->id())?->state());
    }

    public function testEveryWriteOfACandidacyMarksItsElection(): void
    {
        $world = new World();
        $election = $world->nominating();
        $world->clock->modify('2026-12-06 10:00:00 UTC');
        $ann = $world->candidacies->stand('ann', $election->id(), 'Ann');

        self::assertEquals(new DateTimeImmutable('2026-12-06 10:00:00 UTC'), $world->store->find($election->id())?->updatedAt());

        $world->clock->modify('2026-12-07 10:00:00 UTC');
        $world->candidacies->revise('ann', $ann->id(), 'Ann B.');

        self::assertEquals(new DateTimeImmutable('2026-12-07 10:00:00 UTC'), $world->store->find($election->id())?->updatedAt());
    }
}
