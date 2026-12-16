<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\ElectionsBundle\Domain\Enum\DecisionKind;
use Phil\ElectionsBundle\Domain\Enum\DecisionRole;
use Phil\ElectionsBundle\Domain\ValueObject\Decision;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Decision::class)]
final class DecisionTest extends TestCase
{
    public function testWhoDecided(): void
    {
        $at = new DateTimeImmutable('2026-12-05 10:00:00 UTC');

        self::assertEquals(new Decision(DecisionKind::Disqualified, DecisionRole::Manager, 'boss', $at, 'C1', 'Not a member.'), Decision::byManager(DecisionKind::Disqualified, 'boss', $at, 'C1', 'Not a member.'));
        self::assertEquals(new Decision(DecisionKind::Created, DecisionRole::Manager, 'boss', $at), Decision::byManager(DecisionKind::Created, 'boss', $at));
        self::assertEquals(new Decision(DecisionKind::Published, DecisionRole::Scrutineer, 'judge', $at), Decision::byScrutineer(DecisionKind::Published, 'judge', $at));
        self::assertEquals(new Decision(DecisionKind::Eliminated, DecisionRole::Schedule, null, $at, 'C2'), Decision::bySchedule(DecisionKind::Eliminated, $at, 'C2'));
        self::assertEquals(new Decision(DecisionKind::BallotOpened, DecisionRole::Schedule, null, $at), Decision::bySchedule(DecisionKind::BallotOpened, $at));
    }

    public function testTheActorIsLeftOutOrForgotten(): void
    {
        $at = new DateTimeImmutable('2026-12-05 10:00:00 UTC');
        $decision = Decision::byManager(DecisionKind::Disqualified, 'boss', $at, 'C1', 'Not a member.');

        self::assertEquals(new Decision(DecisionKind::Disqualified, DecisionRole::Manager, null, $at, 'C1', 'Not a member.'), $decision->withoutActor());
        self::assertEquals(new Decision(DecisionKind::Disqualified, DecisionRole::Manager, 'deleted-member', $at, 'C1', 'Not a member.'), $decision->forgetting('boss', 'deleted-member'));
        self::assertSame($decision, $decision->forgetting('mod', 'deleted-member'));
    }
}
