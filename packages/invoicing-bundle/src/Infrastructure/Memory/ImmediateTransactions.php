<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Infrastructure\Memory;

use Closure;
use Override;
use Phil\InvoicingBundle\Application\Port\InvoiceTransactions;

/**
 * Runs each change at once: memory has no transaction to open.
 */
final readonly class ImmediateTransactions implements InvoiceTransactions
{
    #[Override]
    public function run(Closure $change): mixed
    {
        return $change();
    }
}
