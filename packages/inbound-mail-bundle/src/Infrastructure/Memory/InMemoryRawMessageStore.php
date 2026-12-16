<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Infrastructure\Memory;

use DateTimeImmutable;
use Override;
use Phil\InboundMailBundle\Domain\Contract\RawMessageStoreInterface;
use Phil\InboundMailBundle\Domain\RawMessage;

/**
 * Keeps raw messages in memory, for tests and for a single process: a worker that stops forgets them.
 */
final class InMemoryRawMessageStore implements RawMessageStoreInterface
{
    /**
     * @var array<string, RawMessage>
     */
    private array $messages = [];

    /**
     * @var array<string, true>
     */
    private array $processed = [];

    #[Override]
    public function add(RawMessage $message): bool
    {
        if (isset($this->messages[$message->key])) {
            return false;
        }

        $this->messages[$message->key] = $message;

        return true;
    }

    #[Override]
    public function get(string $key): ?RawMessage
    {
        return $this->messages[$key] ?? null;
    }

    #[Override]
    public function markProcessed(string $key): void
    {
        if (isset($this->messages[$key])) {
            $this->processed[$key] = true;
        }
    }

    #[Override]
    public function isProcessed(string $key): bool
    {
        return isset($this->processed[$key]);
    }

    #[Override]
    public function unprocessed(DateTimeImmutable $before, int $limit): array
    {
        $waiting = array_filter($this->messages, fn (RawMessage $message): bool => $message->receivedAt < $before && !isset($this->processed[$message->key]));
        uasort($waiting, static fn (RawMessage $one, RawMessage $other): int => $one->receivedAt <=> $other->receivedAt);

        return \array_slice(array_keys($waiting), 0, $limit);
    }

    #[Override]
    public function incinerate(DateTimeImmutable $before): int
    {
        $kept = array_filter($this->messages, static fn (RawMessage $message): bool => $message->receivedAt >= $before);
        $removed = \count($this->messages) - \count($kept);
        $this->messages = $kept;
        $this->processed = array_intersect_key($this->processed, $kept);

        return $removed;
    }
}
