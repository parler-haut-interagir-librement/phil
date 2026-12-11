<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Tests\Unit\Infrastructure;

use JsonException;
use Phil\ChatCommunity\Application\Exception\UnexpectedResponse;
use Phil\ChatCommunity\Domain\Moderation\SanctionKind;
use Phil\ChatCommunity\Infrastructure\Discord\DiscordPayloads;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DiscordPayloads::class)]
final class DiscordPayloadsTest extends TestCase
{
    public function testReadsTheRolesOfAMember(): void
    {
        self::assertSame(['1', '2'], DiscordPayloads::memberRoles('{"roles":["1","2"],"nick":null}'));
        self::assertSame([], DiscordPayloads::memberRoles('{"roles":[]}'));
    }

    public function testReadsATimeoutEvenOnceItsEndHasPassed(): void
    {
        $sanctions = DiscordPayloads::sanctions('{"communication_disabled_until":"2026-12-09T15:30:00.123000+00:00"}', '7');

        self::assertCount(1, $sanctions);
        self::assertSame('7', $sanctions[0]->memberId);
        self::assertSame(SanctionKind::Timeout, $sanctions[0]->kind);
        self::assertSame('2026-12-09T15:30:00.123000+00:00', $sanctions[0]->endsAt?->format('Y-m-d\TH:i:s.uP'));
        self::assertSame('2026-12-09T15:30:00+00:00', DiscordPayloads::sanctions('{"communication_disabled_until":"2026-12-09T15:30:00Z"}', '7')[0]->endsAt?->format(\DATE_ATOM));
    }

    public function testAMemberWithoutTimeoutHasNoSanction(): void
    {
        self::assertSame([], DiscordPayloads::sanctions('{"communication_disabled_until":null}', '7'));
        self::assertSame([], DiscordPayloads::sanctions('{}', '7'));
    }

    public function testReadsTheWidget(): void
    {
        $widget = DiscordPayloads::widget('{"name":"Club","presence_count":0,"instant_invite":"https://discord.com/invite/abc"}');

        self::assertSame('Club', $widget->name);
        self::assertSame(0, $widget->presenceCount);
        self::assertSame('https://discord.com/invite/abc', $widget->inviteUrl);
        self::assertNull(DiscordPayloads::widget('{"name":"Club","presence_count":3,"instant_invite":null}')->inviteUrl);
    }

    public function testReadsAnIdAndACount(): void
    {
        self::assertSame('123', DiscordPayloads::id('{"id":"123"}'));
        self::assertSame(0, DiscordPayloads::userCount('{"user_count":0}'));
        self::assertSame(8, DiscordPayloads::userCount('{"user_count":8}'));
    }

    /**
     * @return iterable<string, array{callable(string): mixed, string, string}>
     */
    public static function unreadable(): iterable
    {
        $roles = DiscordPayloads::memberRoles(...);
        $sanctions = static fn (string $body): array => DiscordPayloads::sanctions($body, '7');
        $widget = DiscordPayloads::widget(...);
        $id = DiscordPayloads::id(...);
        $count = DiscordPayloads::userCount(...);

        yield 'not JSON' => [$roles, '{', 'not JSON'];
        yield 'too deep' => [$roles, str_repeat('[', 32).str_repeat(']', 32), 'not JSON'];
        yield 'deep but read' => [$roles, str_repeat('[', 31).str_repeat(']', 31), 'list of their roles'];
        yield 'not an object' => [$roles, '"roles"', 'not an object'];
        yield 'roles missing' => [$roles, '{}', 'list of their roles'];
        yield 'roles keyed' => [$roles, '{"roles":{"a":"1"}}', 'list of their roles'];
        yield 'role not a string' => [$roles, '{"roles":[1]}', 'not a Discord id'];
        yield 'role not an id' => [$roles, '{"roles":["x"]}', 'not a Discord id'];
        yield 'end not a string' => [$sanctions, '{"communication_disabled_until":5}', 'not an ISO 8601 date'];
        yield 'end not ISO' => [$sanctions, '{"communication_disabled_until":"tomorrow"}', 'not an ISO 8601 date'];
        yield 'end after something else' => [$sanctions, '{"communication_disabled_until":"x2026-12-09T15:30:00Z"}', 'not an ISO 8601 date'];
        yield 'end with a trailing line' => [$sanctions, '{"communication_disabled_until":"2026-12-09T15:30:00Z\n"}', 'not an ISO 8601 date'];
        yield 'end impossible' => [$sanctions, '{"communication_disabled_until":"2026-02-30T15:30:00Z"}', 'not a real date'];
        yield 'end unparsable' => [$sanctions, '{"communication_disabled_until":"2026-13-45T15:30:00Z"}', 'not a real date'];
        yield 'widget without name' => [$widget, '{"presence_count":1}', 'a name and a count'];
        yield 'widget without count' => [$widget, '{"name":"Club"}', 'a name and a count'];
        yield 'widget negative count' => [$widget, '{"name":"Club","presence_count":-1}', 'a name and a count'];
        yield 'invite not https' => [$widget, '{"name":"Club","presence_count":1,"instant_invite":"javascript:alert(1)"}', 'not an https address'];
        yield 'invite not a string' => [$widget, '{"name":"Club","presence_count":1,"instant_invite":7}', 'not an https address'];
        yield 'id missing' => [$id, '{}', 'its Discord id'];
        yield 'id not a string' => [$id, '{"id":123}', 'its Discord id'];
        yield 'id not an id' => [$id, '{"id":"abc"}', 'its Discord id'];
        yield 'count missing' => [$count, '{}', 'comes with it'];
        yield 'count negative' => [$count, '{"user_count":-1}', 'comes with it'];
    }

    /**
     * @param callable(string): mixed $read
     */
    #[DataProvider('unreadable')]
    public function testAnythingElseIsRefused(callable $read, string $body, string $message): void
    {
        $this->expectException(UnexpectedResponse::class);
        $this->expectExceptionMessageIsOrContains($message);

        $read($body);
    }

    public function testTheJsonErrorIsKept(): void
    {
        try {
            DiscordPayloads::id('{');
            self::fail('A body that is not JSON is refused.');
        } catch (UnexpectedResponse $unexpectedResponse) {
            self::assertInstanceOf(JsonException::class, $unexpectedResponse->getPrevious());
        }
    }
}
