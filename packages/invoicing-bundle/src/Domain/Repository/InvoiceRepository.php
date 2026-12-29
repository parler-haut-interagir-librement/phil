<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Domain\Repository;

use DateTimeImmutable;
use Phil\InvoicingBundle\Domain\Model\Invoice;

/**
 * Where invoices are kept.
 */
interface InvoiceRepository
{
    /**
     * Adds the invoice, or replaces the one of the same identifier.
     */
    public function save(Invoice $invoice): void;

    public function find(string $id): ?Invoice;

    /**
     * The invoice as it is now, locked for writing until the transaction ends: what a change starts from.
     */
    public function findForChange(string $id): ?Invoice;

    public function findByNumber(string $number): ?Invoice;

    /**
     * The invoices of a customer, by identifier: in the order they were drafted, with the identifiers of InvoiceDesk.
     *
     * @return list<Invoice>
     */
    public function ofCustomer(string $reference): array;

    /**
     * The open invoices whose due date is before a day, by due date then identifier: those a reminder run reads, a page
     * after the other.
     *
     * @param positive-int $limit
     * @param Invoice|null $after the last invoice of the page before, as it was read
     *
     * @return list<Invoice>
     */
    public function overdue(DateTimeImmutable $on, int $limit, ?Invoice $after = null): array;

    /**
     * Deletes the invoice, if there is one.
     */
    public function remove(string $id): void;
}
