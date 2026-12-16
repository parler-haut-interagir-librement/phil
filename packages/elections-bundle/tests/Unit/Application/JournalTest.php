<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\ElectionsBundle\Application\Candidacies;
use Phil\ElectionsBundle\Application\ElectionCycle;
use Phil\ElectionsBundle\Application\ElectionPages;
use Phil\ElectionsBundle\Application\Elections;
use Phil\ElectionsBundle\Domain\Enum\DecisionKind;
use Phil\ElectionsBundle\Domain\Enum\DecisionRole;
use Phil\ElectionsBundle\Domain\Exception\ElectionNotFound;
use Phil\ElectionsBundle\Domain\ValueObject\Decision;
use Phil\ElectionsBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ElectionsBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Elections::class)]
#[CoversClass(Candidacies::class)]
#[CoversClass(ElectionCycle::class)]
#[CoversClass(ElectionPages::class)]
final class JournalTest extends TestCase
{
    use AssertsThrown;

    public function testEveryDecisionOfAnElectionIsInItsJournal(): void
    {
        $world = new World();
        $election = $world->draft(primary: true);
        $world->clock->modify('+1 hour');
        $world->elections->revise('boss', $election->id(), 'Moderators 2027', 2, 'Two seats.', ['Why?']);
        $world->elections->reschedule('mod', $election->id(), World::schedule(primary: true));
        $world->elections->announce('boss', $election->id());
        $world->at('2026-12-05 00:00:00', $election->id());

        $candidacies = [];

        foreach (['ann', 'bob', 'cat', 'dan', 'eve'] as $member) {
            $candidacies[] = $world->candidacies->stand($member, $election->id(), ucfirst($member));
        }

        $world->candidacies->disqualify('mod', $candidacies[4]->id(), ' Not a member of the forum. ');
        $world->at('2026-12-11 00:00:00', $election->id());
        $world->ballots->vote('v1', $election->id(), [$candidacies[0]->id(), $candidacies[1]->id(), $candidacies[2]->id()]);
        $world->at('2026-12-12 00:00:00', $election->id());
        $world->at('2026-12-15 18:00:00', $election->id());
        $world->clock->modify('2026-12-16 09:00:00 UTC');
        $world->elections->publish('judge', $election->id());

        $created = new DateTimeImmutable('2026-12-04 10:00:00 UTC');
        $revised = new DateTimeImmutable('2026-12-04 11:00:00 UTC');

        self::assertEquals([
            Decision::byManager(DecisionKind::Created, 'boss', $created),
            Decision::byManager(DecisionKind::Revised, 'boss', $revised),
            Decision::byManager(DecisionKind::Rescheduled, 'mod', $revised),
            Decision::byManager(DecisionKind::Announced, 'boss', $revised),
            Decision::bySchedule(DecisionKind::NominationsOpened, new DateTimeImmutable('2026-12-05 00:00:00 UTC')),
            Decision::byManager(DecisionKind::Disqualified, 'mod', new DateTimeImmutable('2026-12-05 00:00:00 UTC'), $candidacies[4]->id(), 'Not a member of the forum.'),
            Decision::bySchedule(DecisionKind::NominationsClosed, new DateTimeImmutable('2026-12-11 00:00:00 UTC')),
            Decision::bySchedule(DecisionKind::PrimaryOpened, new DateTimeImmutable('2026-12-11 00:00:00 UTC')),
            Decision::bySchedule(DecisionKind::Eliminated, new DateTimeImmutable('2026-12-12 00:00:00 UTC'), $candidacies[3]->id()),
            Decision::bySchedule(DecisionKind::BallotOpened, new DateTimeImmutable('2026-12-12 00:00:00 UTC')),
            Decision::bySchedule(DecisionKind::BallotClosed, new DateTimeImmutable('2026-12-15 18:00:00 UTC')),
            Decision::byScrutineer(DecisionKind::Published, 'judge', new DateTimeImmutable('2026-12-16 09:00:00 UTC')),
        ], $world->pages->decisions($election->id(), 'boss'));
    }

    public function testASkippedPrimaryAnAcclamationAndACancellationAreInTheJournal(): void
    {
        $world = new World();
        $election = $world->nominating(primary: true);
        $world->candidacies->stand('ann', $election->id(), 'Ann');
        $world->at('2026-12-12 00:00:00', $election->id());
        $world->elections->publish('judge', $election->id());

        $other = $world->nominating();
        $world->elections->cancel('boss', $other->id(), ' Postponed. ');

        self::assertSame(
            ['created', 'announced', 'nominations_opened', 'nominations_closed', 'primary_skipped', 'acclaimed', 'published'],
            array_map(static fn (Decision $decision): string => $decision->kind->value, $world->pages->decisions($election->id(), null)),
        );
        self::assertEquals(
            Decision::byManager(DecisionKind::Cancelled, 'boss', new DateTimeImmutable('2026-12-05 00:00:00 UTC'), note: 'Postponed.'),
            array_last($world->pages->decisions($other->id(), 'judge')),
        );
    }

    public function testTheMembersWhoDecidedAreSeenByTheManagersAndTheScrutineersOnly(): void
    {
        $world = new World();
        $election = $world->nominating();
        $ann = $world->candidacies->stand('ann', $election->id(), 'Ann');
        $world->candidacies->disqualify('boss', $ann->id(), 'Not a member.');

        $actors = static fn (?string $viewer): array => array_map(static fn (Decision $decision): ?string => $decision->actor, $world->pages->decisions($election->id(), $viewer));
        $roles = static fn (?string $viewer): array => array_map(static fn (Decision $decision): DecisionRole => $decision->role, $world->pages->decisions($election->id(), $viewer));

        self::assertSame(['boss', 'boss', null, 'boss'], $actors('boss'));
        self::assertSame(['boss', 'boss', null, 'boss'], $actors('mod'));
        self::assertSame(['boss', 'boss', null, 'boss'], $actors('judge'));
        self::assertSame([null, null, null, null], $actors('eve'));
        self::assertSame([null, null, null, null], $actors(null));
        self::assertSame([DecisionRole::Manager, DecisionRole::Manager, DecisionRole::Schedule, DecisionRole::Manager], $roles(null));
        self::assertSame('Not a member.', $world->pages->decisions($election->id(), null)[3]->note);
        self::assertSame($ann->id(), $world->pages->decisions($election->id(), null)[3]->candidacyId);
    }

    public function testACandidateWhoManagesSeesNoActor(): void
    {
        $world = new World();
        $election = $world->nominating();
        $world->candidacies->stand('mod', $election->id(), 'Mod');

        self::assertSame([null, null, null], array_map(static fn (Decision $decision): ?string => $decision->actor, $world->pages->decisions($election->id(), 'mod')));
    }

    public function testTheJournalOfADraftIsItsManagers(): void
    {
        $world = new World();
        $election = $world->draft();

        self::assertCount(1, $world->pages->decisions($election->id(), 'boss'));
        self::assertThrown(ElectionNotFound::class, null, static fn (): array => $world->pages->decisions($election->id(), 'eve'));
        self::assertThrown(ElectionNotFound::class, null, static fn (): array => $world->pages->decisions($election->id(), null));
    }

    public function testAnErasedManagerIsForgottenInTheJournal(): void
    {
        $world = new World();
        $election = $world->draft();
        $world->maintenance->forget('boss');

        self::assertSame('deleted-member', $world->pages->decisions($election->id(), 'boss')[0]->actor);
    }
}
