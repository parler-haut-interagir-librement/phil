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

    public function findByNumber(string $number): ?Invoice;

    /**
     * The invoices of a customer, by identifier: in the order they were drafted, with the identifiers of InvoiceDesk.
     *
     * @return list<Invoice>
     */
    public function ofCustomer(string $reference): array;

    /**
     * The open invoices whose due date is before a day, the oldest due first: those a reminder run reads.
     *
     * @param positive-int $limit
     *
     * @return list<Invoice>
     */
    public function overdue(DateTimeImmutable $on, int $limit): array;
}
