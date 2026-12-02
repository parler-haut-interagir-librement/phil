<?php

declare(strict_types=1);

namespace Phil\TrustLevels;

use Phil\TrustLevels\Contract\TrustStoreInterface;

/**
 * The levels in memory, for tests and scripts: they last as long as the object.
 */
final class InMemoryTrustStore implements TrustStoreInterface
{
    /** @var array<string, TrustState> */
    private array $states = [];

    public function find(string $member): ?TrustState
    {
        return $this->states[$member] ?? null;
    }

    public function save(TrustState $state): void
    {
        $this->states[$state->member] = $state;
    }
}
