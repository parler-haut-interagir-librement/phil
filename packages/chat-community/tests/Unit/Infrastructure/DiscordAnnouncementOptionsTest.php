<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Tests\Unit\Infrastructure;

use InvalidArgumentException;
use Phil\ChatCommunity\Domain\Announcement\AllowedMentions;
use Phil\ChatCommunity\Domain\Announcement\Announcement;
use Phil\ChatCommunity\Infrastructure\Discord\DiscordAnnouncementOptions;
use Phil\ChatCommunity\Infrastructure\Discord\Snowflake;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DiscordAnnouncementOptions::class)]
#[CoversClass(Snowflake::class)]
final class DiscordAnnouncementOptionsTest extends TestCase
{
    public function testNoMentionIsParsedByDefault(): void
    {
        self::assertSame(['allowed_mentions' => ['parse' => []]], new DiscordAnnouncementOptions()->for(new Announcement('Hi'))->toArray());
    }

    public function testEveryoneIsParsedOnlyWhenChosen(): void
    {
        self::assertSame(
            ['allowed_mentions' => ['parse' => ['everyone']], 'flags' => DiscordAnnouncementOptions::SUPPRESS_NOTIFICATIONS],
            new DiscordAnnouncementOptions()->for(new Announcement('Hi', AllowedMentions::everyone(), true))->toArray(),
        );
    }

    public function testNamedRolesAndMembersAreListed(): void
    {
        self::assertSame(
            ['allowed_mentions' => ['parse' => [], 'roles' => ['1'], 'users' => ['2', '3']]],
            new DiscordAnnouncementOptions()->for(new Announcement('Hi', AllowedMentions::only(['1'], ['2', '3'])))->toArray(),
        );
    }

    public function testAHundredIdsOfAKindAreAccepted(): void
    {
        $ids = array_map(strval(...), range(1, DiscordAnnouncementOptions::MAXIMUM_IDS));
        $options = new DiscordAnnouncementOptions()->for(new Announcement('Hi', AllowedMentions::only($ids, $ids)))->toArray();

        $allowed = $options['allowed_mentions'];
        self::assertIsArray($allowed);
        self::assertIsArray($allowed['roles']);
        self::assertIsArray($allowed['users']);
        self::assertCount(100, $allowed['roles']);
        self::assertCount(100, $allowed['users']);
    }

    public function testMoreThanAHundredIdsAreRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('100 of each kind at most');

        new DiscordAnnouncementOptions()->for(new Announcement('Hi', AllowedMentions::only(users: array_map(strval(...), range(1, 101)))));
    }

    public function testAnIdThatIsNotADiscordIdIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The role id "everyone" is not a Discord id.');

        new DiscordAnnouncementOptions()->for(new Announcement('Hi', AllowedMentions::only(['everyone'])));
    }

    public function testADiscordIdIsOneToTwentyDigits(): void
    {
        self::assertTrue(Snowflake::isValid('1'));
        self::assertTrue(Snowflake::isValid(str_repeat('9', 20)));
        self::assertFalse(Snowflake::isValid(''));
        self::assertFalse(Snowflake::isValid(str_repeat('9', 21)));
        self::assertFalse(Snowflake::isValid("12\n"));
        self::assertFalse(Snowflake::isValid('a12'));
        self::assertSame('12', Snowflake::assert('12', 'member'));
    }
}
