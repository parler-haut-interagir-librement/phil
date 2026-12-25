<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\ElectionsBundle\Domain\Enum\CandidacyState;
use Phil\ElectionsBundle\Domain\Enum\DecisionKind;
use Phil\ElectionsBundle\Domain\Enum\ElectionPhase;
use Phil\ElectionsBundle\Domain\Model\Candidacy;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\ElectionsBundle\Domain\Repository\ElectionRepository;
use Phil\ElectionsBundle\Domain\ValueObject\Decision;
use Phil\ElectionsBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\TestCase;

/**
 * What every store of the elections does, run against each of them.
 */
abstract class RepositoryContract extends TestCase
{
    protected const string E1 = '01JDRZ0000000000000000000A';

    protected const string E2 = '01JDRZ0000000000000000000B';

    protected const string E3 = '01JDRZ0000000000000000000C';

    protected const string C1 = '01JDRZ0000000000000000001A';

    protected const string C2 = '01JDRZ0000000000000000001B';

    protected const string C3 = '01JDRZ0000000000000000001C';

    abstract protected function store(): ElectionRepository;

    /**
     * Forgets what the store holds in memory, so that the next read reads it again.
     */
    abstract protected function refresh(): void;

    public function testAnElectionIsKeptAndReadBackAsItWas(): void
    {
        $store = $this->store();
        $election = $this->election(self::E1, '2026-12-04 10:00:00', anonymous: false);
        $store->insert($election);
        $this->refresh();

        $read = $store->find(self::E1);

        self::assertNotNull($read);
        self::assertSame(self::E1, $read->id());
        self::assertSame('forum', $read->scope());
        self::assertSame('Moderators 2027', $read->title());
        self::assertSame('Two seats.', $read->description());
        self::assertSame(2, $read->seats());
        self::assertSame(['Why?', 'When?'], $read->questions());
        self::assertFalse($read->isAnonymous());
        self::assertSame('boss', $read->createdBy());
        self::assertEquals(new DateTimeImmutable('2026-12-04 10:00:00 UTC'), $read->createdAt());
        self::assertEquals(new DateTimeImmutable('2026-12-04 10:00:00 UTC'), $read->updatedAt());
        self::assertEquals(World::schedule(), $read->schedule());
        self::assertSame(ElectionPhase::Draft, $read->phase());
        self::assertNull($read->pollId());
        self::assertSame([], $read->elected());
        self::assertFalse($read->isAcclaimed());
        self::assertNull($read->cancelReason());
        self::assertSame(0, $read->revision());
        self::assertNull($store->find(self::E2));
    }

    public function testAnUpdateIsConditionalOnTheRevisionRead(): void
    {
        $store = $this->store();
        $store->insert($this->election(self::E1, '2026-12-04 10:00:00', anonymous: true));
        $this->refresh();

        $first = $store->find(self::E1);
        $second = $store->find(self::E1);
        self::assertNotNull($first);
        self::assertNotNull($second);

        $first->announce(new DateTimeImmutable('2026-12-04 11:00:00 UTC'));
        $first->openNominations(new DateTimeImmutable('2026-12-05 00:00:00 UTC'));
        $first->closeNominations(new DateTimeImmutable('2026-12-10 00:00:00 UTC'));
        $first->openVoting('0192f3c4-0000-7000-8000-000000000001', new DateTimeImmutable('2026-12-12 00:00:00 UTC'));

        self::assertTrue($store->update($first));
        self::assertSame(1, $first->revision());

        $second->cancel('Too late.', new DateTimeImmutable('2026-12-12 00:00:01 UTC'));

        self::assertFalse($store->update($second));
        self::assertSame(0, $second->revision());

        $this->refresh();
        $read = $store->find(self::E1);

        self::assertNotNull($read);
        self::assertSame(ElectionPhase::Voting, $read->phase());
        self::assertSame('0192f3c4-0000-7000-8000-000000000001', $read->pollId());
        self::assertTrue($read->isAnonymous());
        self::assertSame(1, $read->revision());
        self::assertEquals(new DateTimeImmutable('2026-12-12 00:00:00 UTC'), $read->updatedAt());

        $read->closeVoting(new DateTimeImmutable('2026-12-15 18:00:00 UTC'));
        $read->publish([self::C2, self::C1], new DateTimeImmutable('2026-12-16 00:00:00 UTC'));

        self::assertTrue($store->update($read));

        $this->refresh();

        self::assertSame([self::C2, self::C1], $store->find(self::E1)?->elected());
        self::assertSame(2, $store->find(self::E1)->revision());
    }

    public function testAnUnknownElectionIsNotUpdated(): void
    {
        self::assertFalse($this->store()->update($this->election(self::E1, '2026-12-04 10:00:00')));
    }

    public function testACancelledOrAcclaimedElectionIsReadBack(): void
    {
        $store = $this->store();
        $cancelled = $this->election(self::E1, '2026-12-04 10:00:00');
        $acclaimed = $this->election(self::E2, '2026-12-04 10:00:00');
        $store->insert($cancelled);
        $store->insert($acclaimed);

        $cancelled->cancel("Stopped.\nSee the forum.", new DateTimeImmutable('2026-12-04 12:00:00 UTC'));
        $acclaimed->announce(new DateTimeImmutable('2026-12-04 11:00:00 UTC'));
        $acclaimed->openNominations(new DateTimeImmutable('2026-12-05 00:00:00 UTC'));
        $acclaimed->closeNominations(new DateTimeImmutable('2026-12-10 00:00:00 UTC'));
        $acclaimed->acclaim([self::C1], new DateTimeImmutable('2026-12-12 00:00:00 UTC'));

        $store->update($cancelled);
        $store->update($acclaimed);
        $this->refresh();

        self::assertSame("Stopped.\nSee the forum.", $store->find(self::E1)?->cancelReason());
        self::assertSame(ElectionPhase::Cancelled, $store->find(self::E1)->phase());
        self::assertTrue($store->find(self::E2)?->isAcclaimed());
        self::assertSame([self::C1], $store->find(self::E2)->elected());
    }

    public function testTheElectionsOfAScopeTheLatestFirst(): void
    {
        $store = $this->store();
        $store->insert($this->election(self::E1, '2026-12-04 10:00:00'));
        $store->insert($this->election(self::E2, '2026-12-04 12:00:00'));
        $store->insert($this->election(self::E3, '2026-12-04 11:00:00'));
        $store->insert($this->election('01JDRZ0000000000000000000D', '2026-12-04 13:00:00', 'help'));
        $store->insert($this->election('01JDRZ0000000000000000000E', '2026-12-04 11:00:00'));
        $this->refresh();

        self::assertSame([self::E2, '01JDRZ0000000000000000000E', self::E3, self::E1], self::ids($store->ofScope('forum', 10, 0)));
        self::assertSame(['01JDRZ0000000000000000000E', self::E3], self::ids($store->ofScope('forum', 2, 1)));
        self::assertSame([], $store->ofScope('nowhere', 10, 0));
    }

    public function testTheElectionsDueTheMostOverdueFirst(): void
    {
        $store = $this->store();

        foreach ([self::E1, self::E2, self::E3] as $id) {
            $store->insert($this->election($id, '2026-12-04 10:00:00'));
        }

        foreach ([self::E3, self::E1] as $id) {
            $election = $store->find($id);
            self::assertNotNull($election);
            $election->announce(new DateTimeImmutable('2026-12-04 11:00:00 UTC'));
            $store->update($election);
        }

        $nominating = $store->find(self::E1);
        self::assertNotNull($nominating);
        $nominating->openNominations(new DateTimeImmutable('2026-12-05 00:00:00 UTC'));
        $store->update($nominating);
        $this->refresh();

        self::assertSame([], $store->due(new DateTimeImmutable('2026-12-04 23:59:59 UTC'), 10));
        self::assertSame([self::E3], self::ids($store->due(new DateTimeImmutable('2026-12-05 00:00:00 UTC'), 10)));
        self::assertSame([self::E3, self::E1], self::ids($store->due(new DateTimeImmutable('2026-12-10 00:00:00 UTC'), 10)));
        self::assertSame([self::E3], self::ids($store->due(new DateTimeImmutable('2026-12-10 00:00:00 UTC'), 1)));
    }

    public function testTheElectionsDueAtTheSameInstantByTheirIdentifiers(): void
    {
        $store = $this->store();

        foreach ([self::E3, self::E2] as $id) {
            $election = $this->election($id, '2026-12-04 10:00:00');
            $election->announce(new DateTimeImmutable('2026-12-04 11:00:00 UTC'));
            $store->insert($election);
        }

        $this->refresh();

        self::assertSame([self::E2, self::E3], self::ids($store->due(new DateTimeImmutable('2026-12-05 00:00:00 UTC'), 10)));
    }

    public function testWhatTheStoreReturnsIsACopy(): void
    {
        $store = $this->store();
        $election = $this->election(self::E1, '2026-12-04 10:00:00');
        $election->announce(new DateTimeImmutable('2026-12-04 11:00:00 UTC'));

        $store->insert($election);
        $store->addCandidacy($election, $this->candidacy(self::C1, self::E1, 'ann', '2026-12-05 10:00:00'));
        $this->refresh();

        $store->ofScope('forum', 10, 0)[0]->cancel('Gone.', new DateTimeImmutable('2026-12-04 12:00:00 UTC'));
        $store->due(new DateTimeImmutable('2026-12-05 00:00:00 UTC'), 10)[0]->openNominations(new DateTimeImmutable('2026-12-05 00:00:00 UTC'));
        $store->candidacies(self::E1)[0]->withdraw(new DateTimeImmutable('2026-12-05 11:00:00 UTC'));
        $store->candidacy(self::C1)?->withdraw(new DateTimeImmutable('2026-12-05 11:00:00 UTC'));
        $store->candidacyOf(self::E1, 'ann')?->withdraw(new DateTimeImmutable('2026-12-05 11:00:00 UTC'));

        self::assertSame(ElectionPhase::Scheduled, $store->find(self::E1)?->phase());
        self::assertTrue($store->candidacy(self::C1)?->isStanding());
    }

    public function testACandidacyUpdateLeavesTheOthers(): void
    {
        $store = $this->store();
        $election = $this->election(self::E1, '2026-12-04 10:00:00');
        $store->insert($election);
        $store->addCandidacy($election, $this->candidacy(self::C1, self::E1, 'ann', '2026-12-05 10:00:00'));
        $store->addCandidacy($election, $this->candidacy(self::C2, self::E1, 'bob', '2026-12-05 10:00:00'));

        $candidacy = $store->candidacy(self::C1);
        self::assertNotNull($candidacy);
        $candidacy->withdraw(new DateTimeImmutable('2026-12-05 11:00:00 UTC'));
        self::assertTrue($store->updateCandidacies($election, $candidacy));
        $this->refresh();

        self::assertFalse($store->candidacy(self::C1)?->isStanding());
        self::assertTrue($store->candidacy(self::C2)?->isStanding());
        self::assertSame('bob', $store->candidacy(self::C2)->member());
    }

    public function testACandidacyIsWrittenWithItsElection(): void
    {
        $store = $this->store();
        $election = $this->election(self::E1, '2026-12-04 10:00:00');
        $store->insert($election);
        $stale = $store->find(self::E1);
        self::assertNotNull($stale);

        $candidacy = $this->candidacy(self::C1, self::E1, 'ann', '2026-12-05 10:00:00');
        $candidacy->answer([1 => 'Ten hours.', 0 => "To help.\tReally."], 2, new DateTimeImmutable('2026-12-05 10:00:00 UTC'));

        self::assertTrue($store->addCandidacy($election, $candidacy));
        self::assertSame(1, $election->revision());
        self::assertFalse($store->addCandidacy($stale, $this->candidacy(self::C2, self::E1, 'bob', '2026-12-05 11:00:00')));
        self::assertSame(0, $stale->revision());
        self::assertNull($store->candidacy(self::C2));

        $this->refresh();
        $read = $store->candidacy(self::C1);

        self::assertNotNull($read);
        self::assertSame(self::E1, $read->electionId());
        self::assertSame('ann', $read->member());
        self::assertSame('Ann', $read->name());
        self::assertSame('Ten years here.', $read->statement());
        self::assertSame([0 => "To help.\tReally.", 1 => 'Ten hours.'], $read->answers());
        self::assertSame(CandidacyState::Standing, $read->state());
        self::assertNull($read->reason());
        self::assertEquals(new DateTimeImmutable('2026-12-05 10:00:00 UTC'), $read->createdAt());
        self::assertEquals(new DateTimeImmutable('2026-12-05 10:00:00 UTC'), $read->updatedAt());
        self::assertSame(1, $store->find(self::E1)?->revision());
        self::assertSame(self::C1, $store->candidacyOf(self::E1, 'ann')?->id());
        self::assertNull($store->candidacyOf(self::E1, 'bob'));
        self::assertNull($store->candidacyOf(self::E2, 'ann'));
    }

    public function testAMemberStandsOnceEvenWhenTheElectionIsCurrent(): void
    {
        $store = $this->store();
        $election = $this->election(self::E1, '2026-12-04 10:00:00');
        $store->insert($election);
        $store->addCandidacy($election, $this->candidacy(self::C1, self::E1, 'ann', '2026-12-05 10:00:00'));

        self::assertFalse($store->addCandidacy($election, $this->candidacy(self::C2, self::E1, 'ann', '2026-12-05 11:00:00')));
        self::assertSame(1, $election->revision());
        self::assertSame(1, $store->find(self::E1)?->revision());
        self::assertNull($store->candidacy(self::C2));
    }

    public function testACandidacyUpdateIsConditionalOnTheRevisionOfItsElection(): void
    {
        $store = $this->store();
        $election = $this->election(self::E1, '2026-12-04 10:00:00');
        $store->insert($election);
        $store->addCandidacy($election, $this->candidacy(self::C1, self::E1, 'ann', '2026-12-05 10:00:00'));

        $stale = $store->find(self::E1);
        $store->update($election);
        self::assertNotNull($stale);

        $candidacy = $store->candidacy(self::C1);
        self::assertNotNull($candidacy);
        $candidacy->disqualify('Suspended.', new DateTimeImmutable('2026-12-06 10:00:00 UTC'));

        self::assertFalse($store->updateCandidacies($stale, $candidacy));
        self::assertTrue($store->candidacy(self::C1)?->isStanding());
        self::assertTrue($store->updateCandidacies($election, $candidacy));
        self::assertSame(3, $election->revision());

        $this->refresh();

        $read = $store->candidacy(self::C1);

        self::assertSame(CandidacyState::Disqualified, $read?->state());
        self::assertSame('Suspended.', $read->reason());
        self::assertEquals(new DateTimeImmutable('2026-12-06 10:00:00 UTC'), $read->updatedAt());
        self::assertSame(3, $store->find(self::E1)?->revision());
    }

    public function testAnUnknownCandidacyIsNotUpdated(): void
    {
        $store = $this->store();
        $election = $this->election(self::E1, '2026-12-04 10:00:00');
        $store->insert($election);

        self::assertFalse($store->updateCandidacies($election, $this->candidacy(self::C1, self::E1, 'ann', '2026-12-05 10:00:00')));
        self::assertSame(0, $election->revision());
        self::assertSame(0, $store->find(self::E1)?->revision());
    }

    public function testTheCandidaciesOfAnElectionTheEarliestFirst(): void
    {
        $store = $this->store();
        $election = $this->election(self::E1, '2026-12-04 10:00:00');
        $other = $this->election(self::E2, '2026-12-04 10:00:00');
        $store->insert($election);
        $store->insert($other);
        $store->addCandidacy($election, $this->candidacy(self::C2, self::E1, 'bob', '2026-12-05 10:00:00'));
        $store->addCandidacy($election, $this->candidacy(self::C3, self::E1, 'cat', '2026-12-05 09:00:00'));
        $store->addCandidacy($election, $this->candidacy(self::C1, self::E1, 'ann', '2026-12-05 10:00:00'));
        $store->addCandidacy($other, $this->candidacy('01JDRZ0000000000000000001D', self::E2, 'ann', '2026-12-05 08:00:00'));
        $this->refresh();

        self::assertSame([self::C3, self::C1, self::C2], self::ids($store->candidacies(self::E1)));
        self::assertSame([], $store->candidacies(self::E3));
    }

    public function testAnElectionIsRemovedWithItsCandidacies(): void
    {
        $store = $this->store();
        $election = $this->election(self::E1, '2026-12-04 10:00:00');
        $other = $this->election(self::E2, '2026-12-04 10:00:00');
        $store->insert($election);
        $store->insert($other);
        $store->addCandidacy($election, $this->candidacy(self::C1, self::E1, 'ann', '2026-12-05 10:00:00'));
        $store->addCandidacy($other, $this->candidacy(self::C2, self::E2, 'ann', '2026-12-05 10:00:00'));

        $store->remove($election);
        $this->refresh();

        self::assertNull($store->find(self::E1));
        self::assertNull($store->candidacy(self::C1));
        self::assertNotNull($store->find(self::E2));
        self::assertNotNull($store->candidacy(self::C2));
    }

    public function testAnErasedMemberIsForgotten(): void
    {
        $store = $this->store();
        $created = $this->election(self::E1, '2026-12-04 10:00:00', creator: 'ann');
        $stood = $this->election(self::E2, '2026-12-04 10:00:00');
        $untouched = $this->election(self::E3, '2026-12-04 10:00:00');
        $store->insert($created);
        $store->insert($stood);
        $store->insert($untouched);

        $candidacy = $this->candidacy(self::C1, self::E2, 'ann', '2026-12-05 10:00:00');
        $candidacy->answer(['To help.'], 1, new DateTimeImmutable('2026-12-05 10:00:00 UTC'));

        $store->addCandidacy($stood, $candidacy);
        $store->addCandidacy($untouched, $this->candidacy(self::C2, self::E3, 'bob', '2026-12-05 10:00:00'));

        self::assertSame(2, $store->forget('ann', 'deleted-member', 'Former member'));
        self::assertSame(0, $store->forget('ann', 'deleted-member', 'Former member'));
        self::assertFalse($store->update($stood));

        $this->refresh();

        self::assertSame('deleted-member', $store->find(self::E1)?->createdBy());
        self::assertSame(1, $store->find(self::E1)->revision());
        self::assertSame(2, $store->find(self::E2)?->revision());
        self::assertSame(1, $store->find(self::E3)?->revision());

        $forgotten = $store->candidacy(self::C1);

        self::assertSame('deleted-member-'.self::C1, $forgotten?->member());
        self::assertSame('Former member', $forgotten->name());
        self::assertNull($forgotten->statement());
        self::assertSame([], $forgotten->answers());
        self::assertSame(CandidacyState::Standing, $forgotten->state());
        self::assertSame('bob', $store->candidacy(self::C2)?->member());
        self::assertSame('Bob', $store->candidacy(self::C2)->name());
    }

    public function testSeveralCandidatesOfOneElectionAreForgotten(): void
    {
        $store = $this->store();
        $election = $this->election(self::E1, '2026-12-04 10:00:00', creator: 'ann');
        $store->insert($election);
        $store->addCandidacy($election, $this->candidacy(self::C1, self::E1, 'ann', '2026-12-05 10:00:00'));
        $store->addCandidacy($election, $this->candidacy(self::C2, self::E1, 'bob', '2026-12-05 11:00:00'));

        $longest = str_repeat('é', 95);

        self::assertSame(2, $store->forget('ann', $longest, 'Former member'));
        self::assertSame(1, $store->forget('bob', $longest, 'Former member'));

        $this->refresh();

        self::assertSame($longest, $store->find(self::E1)?->createdBy());
        self::assertSame([str_repeat('é', 82).'-'.self::C1, str_repeat('é', 82).'-'.self::C2], array_map(static fn (Candidacy $candidacy): string => $candidacy->member(), $store->candidacies(self::E1)));
    }

    public function testWhatAMemberDidIsListedByPages(): void
    {
        $store = $this->store();

        foreach ([[self::E3, 'ann', self::C2], [self::E1, 'ann', self::C3], [self::E2, 'bob', self::C1]] as [$id, $creator, $candidacy]) {
            $election = $this->election($id, '2026-12-04 10:00:00', creator: $creator);
            $election->record(Decision::byManager(DecisionKind::Created, $creator, new DateTimeImmutable('2026-12-04 10:00:00 UTC')));
            $election->record(Decision::byManager(DecisionKind::Announced, $creator, new DateTimeImmutable('2026-12-04 10:00:00 UTC')));
            $store->insert($election);
            $store->addCandidacy($election, $this->candidacy($candidacy, $id, 'ann' === $creator ? 'cat' : 'dan', '2026-12-05 10:00:00'));
        }

        $this->refresh();

        self::assertSame([self::E1, self::E3], self::ids($store->createdBy('ann', 2)));
        self::assertSame([self::E1], self::ids($store->createdBy('ann', 1)));
        self::assertSame([self::E3], self::ids($store->createdBy('ann', 2, self::E1)));
        self::assertSame([], $store->createdBy('ann', 2, self::E3));
        self::assertSame([self::C2, self::C3], self::ids($store->candidaciesOf('cat', 2)));
        self::assertSame([self::C2], self::ids($store->candidaciesOf('cat', 1)));
        self::assertSame([self::C3], self::ids($store->candidaciesOf('cat', 2, self::C2)));
        self::assertSame([self::E1, self::E3], $store->decidedBy('ann', 2));
        self::assertSame([self::E1], $store->decidedBy('ann', 1));
        self::assertSame([self::E3], $store->decidedBy('ann', 2, self::E1));
        self::assertSame([], $store->decidedBy('cat', 2));

        $store->createdBy('ann', 1)[0]->reassign('ann', 'zoe');
        $store->candidaciesOf('cat', 1)[0]->withdraw(new DateTimeImmutable('2026-12-06 10:00:00 UTC'));

        self::assertSame('ann', $store->find(self::E1)?->createdBy());
        self::assertTrue($store->candidacy(self::C2)?->isStanding());
    }

    public function testAPrimaryIsReadBackAsItWas(): void
    {
        $store = $this->store();
        $election = new Election(self::E1, 'forum', 'Moderators 2027', null, 2, World::schedule(primary: true), [], true, 'boss', new DateTimeImmutable('2026-12-04 10:00:00 UTC'));
        $store->insert($election);
        $this->refresh();

        $read = $store->find(self::E1);

        self::assertNotNull($read);
        self::assertEquals(World::schedule(primary: true), $read->schedule());
        self::assertNull($read->primaryPollId());
        self::assertFalse($read->isPrimarySkipped());

        $election = Election::restore(self::E2, 'forum', 'Moderators 2028', null, 2, World::schedule(primary: true), [], true, 'boss', new DateTimeImmutable('2026-12-04 10:00:00 UTC'), ElectionPhase::Questionnaire, null, 'primary-poll', true, [], false, null, new DateTimeImmutable('2026-12-11 00:00:00 UTC'), 0);
        $store->insert($election);
        $this->refresh();

        $read = $store->find(self::E2);

        self::assertNotNull($read);
        self::assertSame('primary-poll', $read->primaryPollId());
        self::assertTrue($read->isPrimarySkipped());
        self::assertEquals(new DateTimeImmutable('2026-12-12 00:00:00 UTC'), $read->nextPhaseAt());
    }

    public function testTheDecisionsAreWrittenWithTheirElectionInOrder(): void
    {
        $store = $this->store();
        $election = $this->election(self::E1, '2026-12-04 10:00:00');
        $created = Decision::byManager(DecisionKind::Created, 'boss', new DateTimeImmutable('2026-12-04 10:00:00 UTC'));
        $election->record($created);
        $store->insert($election);

        self::assertSame([], $election->pendingDecisions());

        $announced = Decision::byManager(DecisionKind::Announced, 'boss', new DateTimeImmutable('2026-12-04 11:00:00 UTC'));
        $election->record($announced);
        self::assertTrue($store->update($election));

        $disqualified = Decision::byManager(DecisionKind::Disqualified, 'boss', new DateTimeImmutable('2026-12-05 11:00:00 UTC'), self::C1, 'Not a member.');
        $election->record($disqualified);
        self::assertTrue($store->addCandidacy($election, $this->candidacy(self::C1, self::E1, 'ann', '2026-12-05 10:00:00')));

        $candidacy = $store->candidacy(self::C1);
        self::assertNotNull($candidacy);
        $candidacy->eliminate(new DateTimeImmutable('2026-12-12 00:00:00 UTC'));
        $eliminated = Decision::bySchedule(DecisionKind::Eliminated, new DateTimeImmutable('2026-12-12 00:00:00 UTC'), self::C1);
        $opened = Decision::bySchedule(DecisionKind::BallotOpened, new DateTimeImmutable('2026-12-12 00:00:00 UTC'));
        $election->record($eliminated);
        $election->record($opened);
        self::assertTrue($store->updateCandidacies($election, $candidacy));

        $other = $this->election(self::E2, '2026-12-04 10:00:00');
        $other->record(Decision::byManager(DecisionKind::Created, 'mod', new DateTimeImmutable('2026-12-04 09:00:00 UTC')));

        $store->insert($other);
        $this->refresh();

        self::assertEquals([$created, $announced, $disqualified, $eliminated, $opened], $store->decisions(self::E1));
        self::assertCount(1, $store->decisions(self::E2));
        self::assertSame([], $store->decisions(self::E3));
        self::assertSame(CandidacyState::Eliminated, $store->candidacy(self::C1)?->state());
    }

    public function testAWriteRefusedWritesNoneOfItsDecisions(): void
    {
        $store = $this->store();
        $store->insert($this->election(self::E1, '2026-12-04 10:00:00'));

        $first = $store->find(self::E1);
        $second = $store->find(self::E1);
        self::assertNotNull($first);
        self::assertNotNull($second);

        $first->record(Decision::byManager(DecisionKind::Revised, 'boss', new DateTimeImmutable('2026-12-04 11:00:00 UTC')));
        $second->record(Decision::byManager(DecisionKind::Announced, 'mod', new DateTimeImmutable('2026-12-04 11:00:00 UTC')));

        self::assertTrue($store->update($first));
        self::assertFalse($store->update($second));
        self::assertCount(1, $second->pendingDecisions());
        self::assertFalse($store->addCandidacy($second, $this->candidacy(self::C1, self::E1, 'ann', '2026-12-05 10:00:00')));
        self::assertFalse($store->updateCandidacies($second));
        $this->refresh();

        self::assertSame([DecisionKind::Revised], array_map(static fn (Decision $decision): DecisionKind => $decision->kind, $store->decisions(self::E1)));
    }

    public function testCandidaciesAreUpdatedTogetherOrNotAtAll(): void
    {
        $store = $this->store();
        $election = $this->election(self::E1, '2026-12-04 10:00:00');
        $store->insert($election);
        $store->addCandidacy($election, $this->candidacy(self::C1, self::E1, 'ann', '2026-12-05 10:00:00'));
        $store->addCandidacy($election, $this->candidacy(self::C2, self::E1, 'bob', '2026-12-05 10:00:00'));

        $ann = $store->candidacy(self::C1);
        $bob = $store->candidacy(self::C2);
        self::assertNotNull($ann);
        self::assertNotNull($bob);
        $ann->eliminate(new DateTimeImmutable('2026-12-12 00:00:00 UTC'));
        $bob->eliminate(new DateTimeImmutable('2026-12-12 00:00:00 UTC'));
        $ghost = $this->candidacy(self::C3, self::E1, 'cat', '2026-12-05 10:00:00');
        $ghost->eliminate(new DateTimeImmutable('2026-12-12 00:00:00 UTC'));

        self::assertFalse($store->updateCandidacies($election, $ann, $ghost));
        $this->refresh();
        self::assertSame(CandidacyState::Standing, $store->candidacy(self::C1)?->state());
        self::assertSame(2, $store->find(self::E1)?->revision());

        self::assertTrue($store->updateCandidacies($election, $ann, $bob));
        $this->refresh();
        self::assertSame(CandidacyState::Eliminated, $store->candidacy(self::C1)?->state());
        self::assertSame(CandidacyState::Eliminated, $store->candidacy(self::C2)?->state());
        self::assertSame(3, $store->find(self::E1)?->revision());
    }

    public function testAnElectionIsRemovedWithItsJournal(): void
    {
        $store = $this->store();
        $election = $this->election(self::E1, '2026-12-04 10:00:00');
        $election->record(Decision::byManager(DecisionKind::Created, 'boss', new DateTimeImmutable('2026-12-04 10:00:00 UTC')));

        $other = $this->election(self::E2, '2026-12-04 10:00:00');
        $other->record(Decision::byManager(DecisionKind::Created, 'boss', new DateTimeImmutable('2026-12-04 10:00:00 UTC')));

        $store->insert($election);
        $store->insert($other);

        $store->remove($election);
        $this->refresh();

        self::assertSame([], $store->decisions(self::E1));
        self::assertCount(1, $store->decisions(self::E2));
    }

    public function testAnErasedMemberIsForgottenInTheJournals(): void
    {
        $store = $this->store();
        $election = $this->election(self::E1, '2026-12-04 10:00:00');
        $election->record(Decision::byManager(DecisionKind::Created, 'ann', new DateTimeImmutable('2026-12-04 10:00:00 UTC')));
        $election->record(Decision::byManager(DecisionKind::Revised, 'bob', new DateTimeImmutable('2026-12-04 10:00:00 UTC')));
        $election->record(Decision::bySchedule(DecisionKind::NominationsOpened, new DateTimeImmutable('2026-12-05 00:00:00 UTC')));

        $store->insert($election);

        $store->forget('ann', 'deleted-member', 'Former member');
        $this->refresh();

        self::assertSame(['deleted-member', 'bob', null], array_map(static fn (Decision $decision): ?string => $decision->actor, $store->decisions(self::E1)));
    }

    protected function election(string $id, string $createdAt, string $scope = 'forum', bool $anonymous = true, string $creator = 'boss'): Election
    {
        return new Election($id, $scope, 'Moderators 2027', 'Two seats.', 2, World::schedule(), ['Why?', 'When?'], $anonymous, $creator, new DateTimeImmutable($createdAt.' UTC'));
    }

    protected function candidacy(string $id, string $electionId, string $member, string $createdAt): Candidacy
    {
        return new Candidacy($id, $electionId, $member, ucfirst($member), 'Ten years here.', new DateTimeImmutable($createdAt.' UTC'));
    }

    /**
     * @param list<Election>|list<Candidacy> $items
     *
     * @return list<string>
     */
    protected static function ids(array $items): array
    {
        return array_map(static fn (Election|Candidacy $item): string => $item->id(), $items);
    }
}
