<?php

declare(strict_types=1);

namespace Phil\TrustLevels\Contract;

use Phil\TrustLevels\TrustState;

/**
 * Where the members' levels are kept. A member never stored stands at the entry level.
 */
interface TrustStoreInterface
{
    public function find(string $member): ?TrustState;

    /**
     * Keeps the state, replacing the member's former one.
     */
    public function save(TrustState $state): void;
}
