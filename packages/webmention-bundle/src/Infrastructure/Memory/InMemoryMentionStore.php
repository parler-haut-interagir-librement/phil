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

    /** @var array<string, array{int, DateTimeImmutable}> the attempts of the mentions due, and the last one */
    private array $attempts = [];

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

        if (!$mention->due) {
            unset($this->attempts[$mention->id]);
        }
    }

    #[Override]
    public function change(string $id, callable $change): ?Mention
    {
        if (!isset($this->mentions[$id])) {
            return null;
        }

        $changed = $change($this->mentions[$id]);
        $this->save($changed);

        return $changed;
    }

    #[Override]
    public function due(int $limit): array
    {
        $due = $this->sorted(static fn (Mention $mention): bool => $mention->due);
        $turn = fn (Mention $mention): array => [$this->attempts[$mention->id][1] ?? $mention->receivedAt, $this->attempts[$mention->id][0] ?? 0];
        usort($due, static fn (Mention $a, Mention $b): int => $turn($a) <=> $turn($b));

        return \array_slice($due, 0, $limit);
    }

    #[Override]
    public function attempt(string $id, DateTimeImmutable $now, DateTimeImmutable $expired): int
    {
        if (!isset($this->mentions[$id])) {
            return 1;
        }

        [$count, $last] = $this->attempts[$id] ?? [0, null];

        if ($last > $expired) {
            return 0;
        }

        $this->attempts[$id] = [$count + 1, $now];

        return $count + 1;
    }

    #[Override]
    public function countDue(): int
    {
        return \count($this->sorted(static fn (Mention $mention): bool => $mention->due));
    }

    #[Override]
    public function admit(Mention $mention, int $maxDue): bool
    {
        $kept = $this->mentions[$mention->id] ?? null;

        if (true === $kept?->due) {
            return true;
        }

        if ($this->countDue() >= $maxDue) {
            return false;
        }

        $this->save($kept?->resent() ?? Mention::received($mention->id, $mention->source, $mention->target, $mention->receivedAt));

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
    public function after(?string $id, int $limit): array
    {
        $mentions = array_filter($this->mentions, static fn (Mention $mention): bool => strcmp($mention->id, $id ?? '') > 0);
        usort($mentions, static fn (Mention $a, Mention $b): int => strcmp($a->id, $b->id));

        return \array_slice($mentions, 0, $limit);
    }

    #[Override]
    public function remove(string $id): ?Mention
    {
        $removed = $this->mentions[$id] ?? null;
        unset($this->mentions[$id], $this->attempts[$id]);

        return $removed;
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
        $this->attempts = [];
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
