<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Infrastructure\Move;

use Phil\TenancyBundle\Domain\Placement\Placement;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;

/**
 * A move that happened: the rows copied to each table of the target, and whether the source was emptied of them.
 */
final readonly class MoveReport
{
    /**
     * @param array<string, int> $rows      the rows copied, by table; empty when the tenant was already in the target
     * @param array<string, int> $leftovers the rows of the tenant found in the source once it was emptied, by table: a
     *                                      write that was still waiting when the tenant was placed in the target
     * @param bool               $resumed   whether the tenant, already in the target, was still suspended by a move that
     *                                      was interrupted, and was resumed
     */
    public function __construct(
        public TenantId $tenant,
        public Placement $from,
        public Placement $to,
        public array $rows,
        public bool $sourcePurged,
        public array $leftovers = [],
        public bool $resumed = false,
    ) {
    }

    public function moved(): bool
    {
        return !$this->from->equals($this->to);
    }
}
