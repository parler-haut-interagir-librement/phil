<?php

declare(strict_types=1);

namespace Phil\LiveChat\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\LiveChat\Chat;
use Phil\LiveChat\Contract\LiveChatStoreInterface;
use Phil\LiveChat\InMemoryLiveChatStore;

/**
 * The in-memory store, with another request that changes the chat just before each of the next `$races` updates: the
 * chat given is first replaced by `$rival` when one is set, else the update is refused as if the version had moved.
 * With `$finds` set, the chats vanish after that many finds, as if another request had removed them.
 */
final class RacingStore implements LiveChatStoreInterface
{
    public InMemoryLiveChatStore $inner;

    public int $updates = 0;

    /** How many more finds see the chats; null for all of them. */
    public ?int $finds = null;

    public function __construct(
        public int $races = 0,
        public ?Chat $rival = null,
    ) {
        $this->inner = new InMemoryLiveChatStore();
    }

    #[Override]
    public function insert(Chat $chat): void
    {
        $this->inner->insert($chat);
    }

    #[Override]
    public function update(Chat $chat, int $expected): bool
    {
        ++$this->updates;

        if ($this->races > 0) {
            --$this->races;

            if ($this->rival instanceof Chat) {
                $this->inner->update($this->rival, $expected);
                $this->rival = null;
            }

            return false;
        }

        return $this->inner->update($chat, $expected);
    }

    #[Override]
    public function find(ConversationId $id): ?Chat
    {
        if (null !== $this->finds && $this->finds-- <= 0) {
            return null;
        }

        return $this->inner->find($id);
    }

    #[Override]
    public function queue(int $limit): array
    {
        return $this->inner->queue($limit);
    }

    #[Override]
    public function queueLength(): int
    {
        return $this->inner->queueLength();
    }

    #[Override]
    public function activeOf(ParticipantId $agent): array
    {
        return $this->inner->activeOf($agent);
    }

    #[Override]
    public function idleSince(DateTimeImmutable $cutoff, int $limit): array
    {
        return $this->inner->idleSince($cutoff, $limit);
    }

    #[Override]
    public function purgeClosedBefore(DateTimeImmutable $cutoff, int $limit): array
    {
        return $this->inner->purgeClosedBefore($cutoff, $limit);
    }
}
