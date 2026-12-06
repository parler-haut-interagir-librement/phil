<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Unit\Infrastructure;

use Phil\ModerationBundle\Domain\ValueObject\MemberId;
use Phil\TrustLevelsBundle\Infrastructure\Moderation\TrustLevelsTrustedHiders;
use Phil\TrustLevelsBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TrustLevelsTrustedHiders::class)]
final class TrustLevelsTrustedHidersTest extends TestCase
{
    public function testAMemberHidesOnceTheirLevelOpensHidingAContent(): void
    {
        $world = new World();
        $world->evaluations->grant('member-2', 'regular', 'moderator-1', 'Long-standing contributor');
        $world->evaluations->grant('member-3', 'member', 'moderator-1', 'Runs the study group');

        $hiders = new TrustLevelsTrustedHiders($world->trust);

        self::assertFalse($hiders->canHide(MemberId::of('member-1')));
        self::assertFalse($hiders->canHide(MemberId::of('member-3')));
        self::assertTrue($hiders->canHide(MemberId::of('member-2')));
    }

    public function testTheConfiguredPrivilegeDecides(): void
    {
        $world = new World();
        $world->evaluations->grant('member-3', 'member', 'moderator-1', 'Runs the study group');

        self::assertTrue(new TrustLevelsTrustedHiders($world->trust, 'create_group')->canHide(MemberId::of('member-3')));
        self::assertFalse(new TrustLevelsTrustedHiders($world->trust, 'unknown_privilege')->canHide(MemberId::of('member-3')));
    }

    public function testAnIdentifierTheTrustLevelsRefuseIsTrustedWithNothing(): void
    {
        $hiders = new TrustLevelsTrustedHiders(new World()->trust);

        self::assertFalse($hiders->canHide(MemberId::of('member@local')));
        self::assertFalse($hiders->canHide(MemberId::of("member-\xff")));
    }
}
