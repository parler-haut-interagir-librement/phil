<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Fixture;

use Closure;
use Override;
use Phil\InvoicingBundle\Application\Port\InvoiceTransactions;

/**
 * Counts the transactions it runs, and says whether one is open.
 */
final class RecordingTransactions implements InvoiceTransactions
{
    public bool $open = false;

    public int $runs = 0;

    #[Override]
    public function run(Closure $change): mixed
    {
        $this->open = true;
        ++$this->runs;

        try {
            return $change();
        } finally {
            $this->open = false;
        }
    }
}
