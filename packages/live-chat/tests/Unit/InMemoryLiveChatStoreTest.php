<?php

declare(strict_types=1);

namespace Phil\LiveChat\Tests\Unit;

use DateTimeImmutable;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\LiveChat\Chat;
use Phil\LiveChat\ChatStatus;
use Phil\LiveChat\InMemoryLiveChatStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryLiveChatStore::class)]
final class InMemoryLiveChatStoreTest extends TestCase
{
    public function testAnUpdateNeedsTheVersionKept(): void
    {
        $store = new InMemoryLiveChatStore();
        $chat = $this->chat('10:00');

        self::assertFalse($store->update($chat, 1));
        self::assertNull($store->find($chat->id));

        $store->insert($chat);
        $taken = $chat->takenBy(ParticipantId::fromString('agent-1'), $chat->startedAt);

        self::assertFalse($store->update($taken, 2));
        self::assertSame($chat, $store->find($chat->id));
        self::assertTrue($store->update($taken, 1));
        self::assertSame($taken, $store->find($chat->id));
        self::assertFalse($store->update($taken->touched($chat->startedAt), 1));
    }

    public function testTheQueueHoldsWaitingAndOfflineChatsOldestFirst(): void
    {
        $store = new InMemoryLiveChatStore();
        $late = $this->chat('10:05');
        $early = $this->chat('10:01', ChatStatus::Offline);
        $active = $this->chat('10:00', ChatStatus::Active, 'agent-1');
        $closed = $this->chat('09:00', ChatStatus::Closed);

        foreach ([$late, $early, $active, $closed] as $chat) {
            $store->insert($chat);
        }

        self::assertSame([$early, $late], $store->queue(10));
        self::assertSame([$early], $store->queue(1));
        self::assertSame(2, $store->queueLength());
    }

    public function testTheQueueIsSortedWhateverTheOrderOfInsertion(): void
    {
        $chats = [self::chat('10:03'), self::chat('10:01'), self::chat('10:04'), self::chat('10:00'), self::chat('10:02')];
        $sorted = [$chats[3], $chats[1], $chats[4], $chats[0], $chats[2]];

        foreach ([[0, 1, 2, 3, 4], [4, 3, 2, 1, 0], [2, 0, 4, 1, 3]] as $order) {
            $store = new InMemoryLiveChatStore();

            foreach ($order as $index) {
                $store->insert($chats[$index]);
            }

            self::assertSame($sorted, $store->queue(10));
        }
    }

    public function testChatsOfTheSameMomentAreOrderedByIdentifier(): void
    {
        $store = new InMemoryLiveChatStore();
        $one = $this->chat('10:00', id: '00000000-0000-7000-8000-000000000002');
        $two = $this->chat('10:00', id: '00000000-0000-7000-8000-000000000001');
        $store->insert($one);
        $store->insert($two);

        self::assertSame([$two, $one], $store->queue(10));
    }

    public function testTheActiveChatsOfAnAgent(): void
    {
        $store = new InMemoryLiveChatStore();
        $second = $this->chat('10:05', ChatStatus::Active, 'agent-1');
        $first = $this->chat('10:01', ChatStatus::Active, 'agent-1');
        $other = $this->chat('10:00', ChatStatus::Active, 'agent-2');
        $closed = $this->chat('09:00', ChatStatus::Closed, 'agent-1');

        foreach ([$second, $first, $other, $closed] as $chat) {
            $store->insert($chat);
        }

        self::assertSame([$first, $second], $store->activeOf(ParticipantId::fromString('agent-1')));
    }

    public function testTheIdleChats(): void
    {
        $store = new InMemoryLiveChatStore();
        $older = $this->chat('09:00');
        $old = $this->chat('09:30', ChatStatus::Active, 'agent-1');
        $edge = $this->chat('10:00');
        $closed = $this->chat('08:00', ChatStatus::Closed);

        foreach ([$old, $older, $edge, $closed] as $chat) {
            $store->insert($chat);
        }

        $cutoff = new DateTimeImmutable('2026-12-05 10:00:00 UTC');
        self::assertSame([$older, $old], $store->idleSince($cutoff, 10));
        self::assertSame([$older], $store->idleSince($cutoff, 1));
    }

    public function testClosedChatsArePurged(): void
    {
        $store = new InMemoryLiveChatStore();
        $later = $this->chat('08:00')->closed(new DateTimeImmutable('2026-12-05 09:30:00 UTC'));
        $earlier = $this->chat('09:00')->closed(new DateTimeImmutable('2026-12-05 09:00:00 UTC'));
        $edge = $this->chat('09:00')->closed(new DateTimeImmutable('2026-12-05 10:00:00 UTC'));
        $open = $this->chat('07:00');

        foreach ([$later, $earlier, $edge, $open] as $chat) {
            $store->insert($chat);
        }

        $cutoff = new DateTimeImmutable('2026-12-05 10:00:00 UTC');
        self::assertSame([$earlier], $store->purgeClosedBefore($cutoff, 1));
        self::assertNull($store->find($earlier->id));
        self::assertSame($later, $store->find($later->id));
        self::assertSame([$later], $store->purgeClosedBefore($cutoff, 10));
        self::assertSame($edge, $store->find($edge->id));
        self::assertSame($open, $store->find($open->id));
        self::assertSame([$edge], $store->purgeClosedBefore($cutoff->modify('+1 second'), 10));
        self::assertSame([], $store->purgeClosedBefore($cutoff->modify('+1 day'), 10));
    }

    public function testSeveralClosedChatsArePurgedAtOnce(): void
    {
        $store = new InMemoryLiveChatStore();
        $one = self::chat('08:00')->closed(new DateTimeImmutable('2026-12-05 08:30:00 UTC'));
        $two = self::chat('09:00')->closed(new DateTimeImmutable('2026-12-05 09:30:00 UTC'));
        $store->insert($two);
        $store->insert($one);

        self::assertSame([$one, $two], $store->purgeClosedBefore(new DateTimeImmutable('2026-12-05 10:00:00 UTC'), 10));
        self::assertNull($store->find($one->id));
        self::assertNull($store->find($two->id));
    }

    private function chat(string $at, ChatStatus $status = ChatStatus::Waiting, ?string $agent = null, ?string $id = null): Chat
    {
        $moment = new DateTimeImmutable('2026-12-05 '.$at.':00 UTC');

        return new Chat(
            null === $id ? ConversationId::generate() : ConversationId::fromString($id),
            ParticipantId::fromString('visitor-'.$at),
            Chat::hash('token'),
            null,
            $status,
            null === $agent ? null : ParticipantId::fromString($agent),
            $moment,
            $moment,
            ChatStatus::Closed === $status ? $moment : null,
        );
    }
}
