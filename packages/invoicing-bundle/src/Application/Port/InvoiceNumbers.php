<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Application\Port;

/**
 * The numbers of issued invoices: one series without gaps, the next number taken inside the transaction that stores the
 * invoice, given back if it rolls back.
 */
interface InvoiceNumbers
{
    public function next(): string;
}
