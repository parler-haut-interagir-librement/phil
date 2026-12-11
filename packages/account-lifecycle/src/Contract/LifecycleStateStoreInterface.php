<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Contract;

use DateTimeImmutable;
use Phil\AccountLifecycle\Exception\StaleLifecycleState;
use Phil\AccountLifecycle\LifecycleState;

/**
 * Where the states of the warned accounts are kept, one per account.
 */
interface LifecycleStateStoreInterface
{
    public function find(string $accountId): ?LifecycleState;

    /**
     * The states whose next look is due at `$now` or earlier, by account identifier in ascending byte order, after
     * `$after` when given, `$limit` at most.
     *
     * @param positive-int $limit
     *
     * @return list<LifecycleState>
     */
    public function due(DateTimeImmutable $now, ?string $after, int $limit): array;

    /**
     * Saves the state over the revision it carries — none stored for revision 0 — and returns it at its new revision.
     *
     * @throws StaleLifecycleState when the store holds another revision
     */
    public function save(LifecycleState $state): LifecycleState;

    /**
     * Removes the state at the revision it carries.
     *
     * @throws StaleLifecycleState when the store holds another revision, or none
     */
    public function remove(LifecycleState $state): void;
}
