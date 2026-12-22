<?php

declare(strict_types=1);

namespace Phil\Bench\Contract;

/**
 * A benchmark that knows how many SQL queries it sent, from a middleware of DBAL or a logger: the worker reads the
 * count around the measured calls.
 */
interface CountsQueries
{
    /**
     * The queries sent since the benchmark was created.
     */
    public function queryCount(): int;
}
