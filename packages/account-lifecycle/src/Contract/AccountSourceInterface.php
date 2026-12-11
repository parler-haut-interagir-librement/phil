<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Contract;

use DateTimeImmutable;
use Phil\AccountLifecycle\AccountSnapshot;

/**
 * The application's accounts, as the lifecycle reads them.
 */
interface AccountSourceInterface
{
    public function find(string $accountId): ?AccountSnapshot;

    /**
     * The accounts inactive since `$before` or earlier — their last activity, and the end of their last relation, both
     * at `$before` at the latest —, by identifier in ascending byte order, after `$after` when given, `$limit` at most.
     *
     * @param positive-int $limit
     *
     * @return list<AccountSnapshot>
     */
    public function inactiveSince(DateTimeImmutable $before, ?string $after, int $limit): array;

    /**
     * Records activity on the account: the keep-alive link counts as a sign-in.
     */
    public function markActive(string $accountId, DateTimeImmutable $at): void;
}
