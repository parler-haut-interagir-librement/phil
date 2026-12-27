<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application;

use Closure;
use Override;
use Phil\ReputationBundle\Application\Contract\LedgerTransactionInterface;

/**
 * Runs the writes as they come, for the memory store.
 */
final readonly class NoTransaction implements LedgerTransactionInterface
{
    #[Override]
    public function run(Closure $work): mixed
    {
        return $work();
    }
}
