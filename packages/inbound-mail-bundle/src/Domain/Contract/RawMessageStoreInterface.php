<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\InboundMailBundle\Domain\RawMessage;

/**
 * Where raw messages wait to be processed and stay until they are incinerated, with whether each was processed: a
 * message kept but never processed — a handler that failed, a worker stopped — is processed again when it is received
 * again, and `phil:inbound-mail:replay` finds it.
 */
interface RawMessageStoreInterface
{
    /**
     * Keeps a message under its key.
     *
     * @return bool true when the message is new, false when a message of the same key is already kept
     */
    public function add(RawMessage $message): bool;

    /**
     * The message of a key, or null when none is kept under it.
     */
    public function get(string $key): ?RawMessage;

    /**
     * Notes that the message of a key was processed, whatever its outcome.
     */
    public function markProcessed(string $key): void;

    public function isProcessed(string $key): bool;

    /**
     * The keys of the messages received before a moment and never processed, oldest first, at most `$limit`.
     *
     * @return list<string>
     */
    public function unprocessed(DateTimeImmutable $before, int $limit): array;

    /**
     * Removes the messages received before a moment, and what is noted of them.
     *
     * @return int how many were removed
     */
    public function incinerate(DateTimeImmutable $before): int;
}
