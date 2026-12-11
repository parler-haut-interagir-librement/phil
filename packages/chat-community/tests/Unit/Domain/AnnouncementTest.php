<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Tests\Unit\Domain;

use InvalidArgumentException;
use Phil\ChatCommunity\Domain\Announcement\AllowedMentions;
use Phil\ChatCommunity\Domain\Announcement\Announcement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Announcement::class)]
#[CoversClass(AllowedMentions::class)]
final class AnnouncementTest extends TestCase
{
    public function testAnAnnouncementNotifiesNoOneByDefault(): void
    {
        $announcement = new Announcement('The @everyone quoted here stays text');

        self::assertSame('The @everyone quoted here stays text', $announcement->content);
        self::assertFalse($announcement->mentions->everyone);
        self::assertSame([], $announcement->mentions->roles);
        self::assertSame([], $announcement->mentions->users);
        self::assertFalse($announcement->silent);
    }

    public function testEveryoneIsAnExplicitChoice(): void
    {
        $announcement = new Announcement('Doors open', AllowedMentions::everyone(), true);

        self::assertTrue($announcement->mentions->everyone);
        self::assertSame([], $announcement->mentions->roles);
        self::assertSame([], $announcement->mentions->users);
        self::assertTrue($announcement->silent);
    }

    public function testOnlyTheNamedRolesAndMembersAreNotified(): void
    {
        $mentions = AllowedMentions::only(['10', '10', '11'], ['20']);

        self::assertFalse($mentions->everyone);
        self::assertSame(['10', '11'], $mentions->roles);
        self::assertSame(['20'], $mentions->users);
        self::assertSame([], AllowedMentions::only()->roles);
    }

    public function testAMentionNeedsAnId(): void
    {
        $this->expectException(InvalidArgumentException::class);

        AllowedMentions::only(users: ['20', '']);
    }

    public function testAnAnnouncementNeedsText(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Announcement(" \n");
    }
}
