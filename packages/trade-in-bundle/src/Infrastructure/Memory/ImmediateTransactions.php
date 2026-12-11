<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Infrastructure\Memory;

use Closure;
use Override;
use Phil\TradeInBundle\Application\Port\TradeInTransactions;

/**
 * Runs each change at once: memory has no transaction to open.
 */
final readonly class ImmediateTransactions implements TradeInTransactions
{
    #[Override]
    public function run(Closure $change): mixed
    {
        return $change();
    }
}
