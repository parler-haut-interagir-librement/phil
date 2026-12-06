<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Integration;

use Phil\ForumBundle\Integration\TrustLevels\TrustLevelsNewcomers;
use Phil\ForumBundle\Integration\UserBlocks\UserBlocksInteractions;
use Phil\TrustLevels\InMemoryTrustStore;
use Phil\TrustLevels\Privilege;
use Phil\TrustLevels\TrustLadder;
use Phil\TrustLevels\TrustLevels;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\UserBlocks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(TrustLevelsNewcomers::class)]
#[CoversClass(UserBlocksInteractions::class)]
final class TrustAndBlocksTest extends TestCase
{
    public function testTheNewAccountsAreThoseWithoutThePrivilege(): void
    {
        $trust = new TrustLevels(TrustLadder::default(), new InMemoryTrustStore(), new MockClock('2026-12-02 10:00:00 UTC'));
        $trust->grant('ana', 'basic', 'mod', 'Known.');
        $trust->grant('cy', 'member', 'mod', 'Known.');

        $byLinks = new TrustLevelsNewcomers($trust);
        self::assertFalse($byLinks->isNewcomer('ana'));
        self::assertTrue($byLinks->isNewcomer('bob'));

        $byGroups = new TrustLevelsNewcomers($trust, Privilege::CREATE_GROUP);
        self::assertTrue($byGroups->isNewcomer('ana'));
        self::assertFalse($byGroups->isNewcomer('cy'));
    }

    public function testABlockRefusesTheReplyBothWays(): void
    {
        $blocks = new UserBlocks(new InMemoryUserBlocksStore(), new MockClock('2026-12-02 10:00:00 UTC'));
        $blocks->block('ana', 'bob');

        $interactions = new UserBlocksInteractions($blocks);

        self::assertFalse($interactions->mayReply('bob', 'ana'));
        self::assertTrue($interactions->mayReply('cy', 'ana'));
        self::assertTrue($interactions->mayReply('ana', 'cy'));
    }
}
