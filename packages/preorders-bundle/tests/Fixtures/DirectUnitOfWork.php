<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Tests\Fixtures;

use Override;
use Phil\PreordersBundle\Application\Port\UnitOfWork;

/**
 * Runs the work without a transaction, for the stores in memory.
 */
final readonly class DirectUnitOfWork implements UnitOfWork
{
    #[Override]
    public function transactional(callable $work): mixed
    {
        return $work();
    }
}
