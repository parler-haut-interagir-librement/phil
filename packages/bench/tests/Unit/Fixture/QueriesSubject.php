<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

use Override;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;
use Phil\Bench\Attribute\WorkerMode;
use Phil\Bench\Contract\CountsQueries;

/**
 * Sends three queries per call, and two before the first.
 */
#[Revs(4)]
#[Iterations(2)]
final class QueriesSubject implements CountsQueries
{
    private int $queries = 2;

    public function benchThreeQueries(): void
    {
        $this->queries += 3;
    }

    #[WorkerMode]
    public function benchThreeQueriesPerRequest(): void
    {
        $this->queries += 3;
    }

    #[Override]
    public function queryCount(): int
    {
        return $this->queries;
    }
}
