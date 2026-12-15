<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Infrastructure\Memory;

use DateTimeImmutable;
use Override;
use Phil\Url\Url;
use Phil\WebmentionBundle\Domain\Contract\MentionStore;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Domain\MentionStatus;

/**
 * The mentions in memory, for tests and for an application that keeps none; emptied by `reset()`.
 */
final class InMemoryMentionStore implements MentionStore
{
    /** @var array<string, Mention> by identifier, in the order received */
    private array $mentions = [];

    #[Override]
    public function find(string $id): ?Mention
    {
        return $this->mentions[$id] ?? null;
    }

    #[Override]
    public function findPair(Url $source, Url $target): ?Mention
    {
        foreach ($this->mentions as $mention) {
            if ($mention->source->equals($source) && $mention->target->equals($target)) {
                return $mention;
            }
        }

        return null;
    }

    #[Override]
    public function save(Mention $mention): void
    {
        $this->mentions[$mention->id] = $mention;
    }

    #[Override]
    public function due(int $limit): array
    {
        return \array_slice($this->sorted(static fn (Mention $mention): bool => $mention->due), 0, $limit);
    }

    #[Override]
    public function countDue(): int
    {
        return \count($this->sorted(static fn (Mention $mention): bool => $mention->due));
    }

    #[Override]
    public function admit(Mention $mention, int $maxDue): bool
    {
        if ($this->countDue() >= $maxDue) {
            return false;
        }

        $this->save($mention);

        return true;
    }

    #[Override]
    public function forTarget(Url $target, array $statuses): array
    {
        return $this->sorted(static fn (Mention $mention): bool => $mention->target->equals($target) && \in_array($mention->status, $statuses, true));
    }

    #[Override]
    public function withStatus(MentionStatus $status, int $limit): array
    {
        return \array_slice($this->sorted(static fn (Mention $mention): bool => $status === $mention->status), 0, $limit);
    }

    #[Override]
    public function remove(string $id): void
    {
        unset($this->mentions[$id]);
    }

    #[Override]
    public function purge(DateTimeImmutable $before): int
    {
        $purged = $this->sorted(static fn (Mention $mention): bool => !$mention->due && $mention->status->isDiscarded() && $mention->settledAt() < $before);

        foreach ($purged as $mention) {
            unset($this->mentions[$mention->id]);
        }

        return \count($purged);
    }

    public function reset(): void
    {
        $this->mentions = [];
    }

    /**
     * @param callable(Mention): bool $filter
     *
     * @return list<Mention>
     */
    private function sorted(callable $filter): array
    {
        $mentions = array_filter($this->mentions, $filter);
        usort($mentions, static fn (Mention $a, Mention $b): int => [$a->receivedAt, $a->id] <=> [$b->receivedAt, $b->id]);

        return $mentions;
    }
}
