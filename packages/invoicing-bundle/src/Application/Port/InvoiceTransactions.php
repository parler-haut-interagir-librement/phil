<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Application\Port;

use Closure;
use Phil\InvoicingBundle\Domain\Exception\InvoiceBusy;

/**
 * Runs a change in one transaction of the store, so that an invoice and the number it takes are saved or rolled back
 * together. A change the store gives up for another one may be run again: it reads what it changes itself, and sends
 * nothing.
 */
interface InvoiceTransactions
{
    /**
     * @template T
     *
     * @param Closure(): T $change
     *
     * @return T
     *
     * @throws InvoiceBusy when the store gives the change up each time
     */
    public function run(Closure $change): mixed;
}
