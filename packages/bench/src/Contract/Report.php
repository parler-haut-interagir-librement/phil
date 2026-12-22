<?php

declare(strict_types=1);

namespace Phil\Bench\Contract;

use Phil\Bench\Comparison;
use Phil\Bench\Failure;
use Phil\Bench\Result;

/**
 * Presents a run, from its outcomes as they arrive.
 */
interface Report
{
    public function add(Result|Failure $outcome, ?Comparison $comparison = null): void;

    /**
     * Writes what waited for the last outcome.
     */
    public function finish(): void;
}
