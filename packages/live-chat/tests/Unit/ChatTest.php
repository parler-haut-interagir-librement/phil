<?php

declare(strict_types=1);

namespace Phil\LiveChat\Tests\Unit;

use DateTimeImmutable;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\LiveChat\Chat;
use Phil\LiveChat\ChatStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Chat::class)]
#[CoversClass(ChatStatus::class)]
final class ChatTest extends TestCase
{
    private Chat $chat;

    protected function setUp(): void
    {
        $this->chat = new Chat(
            ConversationId::generate(),
            ParticipantId::fromString('visitor-1'),
            Chat::hash('token'),
            'Ada',
            ChatStatus::Waiting,
            null,
            new DateTimeImmutable('2026-12-05 10:00:00'),
            new DateTimeImmutable('2026-12-05 10:00:00'),
        );
    }

    public function testTheTokenOpensTheChat(): void
    {
        self::assertSame(hash('sha256', 'token'), Chat::hash('token'));
        self::assertTrue($this->chat->opensWith('token'));
        self::assertFalse($this->chat->opensWith('Token'));
        self::assertFalse($this->chat->opensWith(''));
    }

    public function testEachChangeKeepsWhatItDoesNotChange(): void
    {
        $agent = ParticipantId::fromString('agent-1');
        $taken = $this->chat->takenBy($agent, new DateTimeImmutable('2026-12-05 10:01:00'));

        self::assertTrue($taken->isAssignedTo($agent));
        self::assertFalse($this->chat->isAssignedTo($agent));
        self::assertFalse($taken->isAssignedTo(ParticipantId::fromString('agent-2')));
        self::assertSame(2, $taken->version);
        self::assertSame($this->chat->id, $taken->id);
        self::assertSame($this->chat->visitor, $taken->visitor);
        self::assertSame($this->chat->tokenHash, $taken->tokenHash);
        self::assertSame('Ada', $taken->visitorName);
        self::assertSame($this->chat->startedAt, $taken->startedAt);
        self::assertSame('2026-12-05 10:01:00', $taken->lastActivityAt->format('Y-m-d H:i:s'));

        $sent = $taken->transcriptSent()->transcriptSent();
        self::assertSame(2, $sent->transcriptsSent);
        self::assertSame(4, $sent->version);
        self::assertSame($agent, $sent->agent);
        self::assertSame(ChatStatus::Active, $sent->status);

        $closed = $sent->closed(new DateTimeImmutable('2026-12-05 10:05:00'));
        self::assertSame('2026-12-05 10:05:00', $closed->closedAt?->format('Y-m-d H:i:s'));
        self::assertSame($taken->lastActivityAt, $closed->lastActivityAt);
        self::assertSame(2, $closed->transcriptsSent);
        self::assertSame($agent, $closed->agent);

        $sentAfter = $closed->transcriptSent();
        self::assertSame($closed->closedAt, $sentAfter->closedAt);
        self::assertSame(ChatStatus::Closed, $sentAfter->status);

        $touched = $taken->touched(new DateTimeImmutable('2026-12-05 10:03:00'));
        self::assertSame(ChatStatus::Active, $touched->status);
        self::assertSame($agent, $touched->agent);
        self::assertNull($touched->closedAt);
        self::assertSame('2026-12-05 10:03:00', $touched->lastActivityAt->format('Y-m-d H:i:s'));
    }
}
