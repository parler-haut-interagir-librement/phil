<?php

declare(strict_types=1);

namespace Phil\LiveChat\Contract;

use DateTimeImmutable;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\LiveChat\Chat;

/**
 * Where the chats are kept. Their messages are not: they live in the conversations of phil/conversation-bundle.
 */
interface LiveChatStoreInterface
{
    public function insert(Chat $chat): void;

    /**
     * Replaces the kept chat of the same identifier by this one, only if the kept one is at version `$expected`.
     *
     * @return bool whether the chat was replaced
     */
    public function update(Chat $chat, int $expected): bool;

    public function find(ConversationId $id): ?Chat;

    /**
     * Up to `$limit` chats waiting for an agent, online or offline, the oldest first.
     *
     * @param positive-int $limit
     *
     * @return list<Chat>
     */
    public function queue(int $limit): array;

    /**
     * How many chats wait for an agent, online or offline.
     */
    public function queueLength(): int;

    /**
     * The open chats the agent answers, the oldest first.
     *
     * @return list<Chat>
     */
    public function activeOf(ParticipantId $agent): array;

    /**
     * Up to `$limit` open chats whose last activity came before `$cutoff`, the oldest activity first.
     *
     * @param positive-int $limit
     *
     * @return list<Chat>
     */
    public function idleSince(DateTimeImmutable $cutoff, int $limit): array;

    /**
     * Removes up to `$limit` chats closed before `$cutoff`, and gives them back.
     *
     * @param positive-int $limit
     *
     * @return list<Chat>
     */
    public function purgeClosedBefore(DateTimeImmutable $cutoff, int $limit): array;
}
