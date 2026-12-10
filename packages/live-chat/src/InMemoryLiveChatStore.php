<?php

declare(strict_types=1);

namespace Phil\LiveChat;

use DateTimeImmutable;
use Override;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\LiveChat\Contract\LiveChatStoreInterface;

/**
 * The chats in memory, for tests and scripts: they last as long as the object.
 */
final class InMemoryLiveChatStore implements LiveChatStoreInterface
{
    /** @var array<string, Chat> */
    private array $chats = [];

    #[Override]
    public function insert(Chat $chat): void
    {
        $this->chats[$chat->id->value] = $chat;
    }

    #[Override]
    public function update(Chat $chat, int $expected): bool
    {
        $kept = $this->chats[$chat->id->value] ?? null;

        if (!$kept instanceof Chat || $kept->version !== $expected) {
            return false;
        }

        $this->chats[$chat->id->value] = $chat;

        return true;
    }

    #[Override]
    public function find(ConversationId $id): ?Chat
    {
        return $this->chats[$id->value] ?? null;
    }

    #[Override]
    public function queue(int $limit): array
    {
        return \array_slice($this->sorted(
            array_filter($this->chats, static fn (Chat $chat): bool => $chat->status->isQueued()),
            static fn (Chat $chat): DateTimeImmutable => $chat->startedAt,
        ), 0, $limit);
    }

    #[Override]
    public function queueLength(): int
    {
        return \count(array_filter($this->chats, static fn (Chat $chat): bool => $chat->status->isQueued()));
    }

    #[Override]
    public function activeOf(ParticipantId $agent): array
    {
        return $this->sorted(
            array_filter($this->chats, static fn (Chat $chat): bool => ChatStatus::Active === $chat->status && $chat->isAssignedTo($agent)),
            static fn (Chat $chat): DateTimeImmutable => $chat->startedAt,
        );
    }

    #[Override]
    public function idleSince(DateTimeImmutable $cutoff, int $limit): array
    {
        return \array_slice($this->sorted(
            array_filter($this->chats, static fn (Chat $chat): bool => $chat->isOpen() && $chat->lastActivityAt < $cutoff),
            static fn (Chat $chat): DateTimeImmutable => $chat->lastActivityAt,
        ), 0, $limit);
    }

    #[Override]
    public function purgeClosedBefore(DateTimeImmutable $cutoff, int $limit): array
    {
        $purged = \array_slice($this->sorted(
            array_filter($this->chats, static fn (Chat $chat): bool => $chat->closedAt instanceof DateTimeImmutable && $chat->closedAt < $cutoff),
            static fn (Chat $chat): DateTimeImmutable => $chat->closedAt ?? $chat->startedAt,
        ), 0, $limit);

        foreach ($purged as $chat) {
            unset($this->chats[$chat->id->value]);
        }

        return $purged;
    }

    /**
     * @param array<string, Chat>               $chats
     * @param callable(Chat): DateTimeImmutable $moment
     *
     * @return list<Chat>
     */
    private function sorted(array $chats, callable $moment): array
    {
        usort($chats, static fn (Chat $one, Chat $other): int => [$moment($one), $one->id->value] <=> [$moment($other), $other->id->value]);

        return $chats;
    }
}
