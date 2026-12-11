<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Tests\Fixtures;

use DateTimeImmutable;
use Phil\AccountLifecycle\Contract\LifecycleStateStoreInterface;
use Phil\AccountLifecycle\Exception\StaleLifecycleState;
use Phil\AccountLifecycle\LifecycleState;

/**
 * A store whose states another process always saved just before: every save is stale.
 */
class StaleStore implements LifecycleStateStoreInterface
{
    public function __construct(
        private readonly LifecycleStateStoreInterface $inner,
    ) {
    }

    public function find(string $accountId): ?LifecycleState
    {
        return $this->inner->find($accountId);
    }

    public function due(DateTimeImmutable $now, ?string $after, int $limit): array
    {
        return $this->inner->due($now, $after, $limit);
    }

    public function save(LifecycleState $state): LifecycleState
    {
        throw StaleLifecycleState::at($state->accountId, $state->revision, $state->revision + 1);
    }

    public function remove(LifecycleState $state): void
    {
        throw StaleLifecycleState::at($state->accountId, $state->revision, $state->revision + 1);
    }
}
