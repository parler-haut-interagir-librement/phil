<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Application\Port;

use Closure;

/**
 * Runs a change in one transaction of the store, so that an invoice and the number it takes are saved or rolled back
 * together.
 */
interface InvoiceTransactions
{
    /**
     * @template T
     *
     * @param Closure(): T $change
     *
     * @return T
     */
    public function run(Closure $change): mixed;
}
