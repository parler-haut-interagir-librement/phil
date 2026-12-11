<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Application\Port;

use Phil\InvoicingBundle\Domain\Exception\InvoiceNotSent;
use Phil\InvoicingBundle\Domain\Model\Invoice;

/**
 * Sends invoices and their reminders to customers: by email, through the application's own templates and channels.
 */
interface InvoiceSender
{
    /**
     * @throws InvoiceNotSent
     */
    public function send(Invoice $invoice): void;

    /**
     * @param positive-int $step the reminder's step, from 1: its wording may grow firmer with each
     *
     * @throws InvoiceNotSent
     */
    public function remind(Invoice $invoice, int $step): void;
}
