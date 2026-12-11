<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle;

use DateTimeImmutable;
use Phil\AccountLifecycle\Contract\LifecycleStateStoreInterface;
use Phil\AccountLifecycle\Exception\StaleLifecycleState;

/**
 * The states in memory, for tests and for a single process.
 */
final class InMemoryLifecycleStateStore implements LifecycleStateStoreInterface
{
    /** @var array<string, LifecycleState> */
    private array $states = [];

    public function find(string $accountId): ?LifecycleState
    {
        return $this->states[$accountId] ?? null;
    }

    public function due(DateTimeImmutable $now, ?string $after, int $limit): array
    {
        $due = array_filter(
            $this->states,
            static fn (LifecycleState $state): bool => $state->nextCheckAt <= $now && (null === $after || strcmp($state->accountId, $after) > 0),
        );
        usort($due, static fn (LifecycleState $a, LifecycleState $b): int => strcmp($a->accountId, $b->accountId));

        return \array_slice($due, 0, $limit);
    }

    public function save(LifecycleState $state): LifecycleState
    {
        $stored = $this->states[$state->accountId] ?? null;

        if ($stored?->revision !== (0 === $state->revision ? null : $state->revision)) {
            throw StaleLifecycleState::at($state->accountId, $state->revision, $stored?->revision);
        }

        return $this->states[$state->accountId] = $state->atRevision($state->revision + 1);
    }

    public function remove(LifecycleState $state): void
    {
        $stored = $this->states[$state->accountId] ?? null;

        if ($stored?->revision !== $state->revision) {
            throw StaleLifecycleState::at($state->accountId, $state->revision, $stored?->revision);
        }

        unset($this->states[$state->accountId]);
    }
}
