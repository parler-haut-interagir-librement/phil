<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Infrastructure\Memory;

use DateTimeImmutable;
use Override;
use Phil\InvoicingBundle\Domain\Model\Invoice;
use Phil\InvoicingBundle\Domain\Repository\InvoiceRepository;
use Phil\InvoicingBundle\Infrastructure\Storage\InvoiceDocument;

/**
 * The invoices in memory, for tests and demonstrations: each is kept as its stored document, so that a change made to
 * an invoice read from here reaches the store only when it is saved, as with a database.
 */
final class InMemoryInvoiceRepository implements InvoiceRepository
{
    /** @var array<string, string> id → document */
    private array $documents = [];

    #[Override]
    public function save(Invoice $invoice): void
    {
        $this->documents[$invoice->id] = InvoiceDocument::encode($invoice);
    }

    #[Override]
    public function find(string $id): ?Invoice
    {
        return isset($this->documents[$id]) ? InvoiceDocument::decode($id, $this->documents[$id]) : null;
    }

    #[Override]
    public function findForChange(string $id): ?Invoice
    {
        return $this->find($id);
    }

    #[Override]
    public function findByNumber(string $number): ?Invoice
    {
        return array_find($this->all(), static fn (Invoice $invoice): bool => $invoice->number() === $number);
    }

    #[Override]
    public function ofCustomer(string $reference): array
    {
        return array_values(array_filter($this->all(), static fn (Invoice $invoice): bool => $invoice->customer->reference === $reference));
    }

    #[Override]
    public function overdue(DateTimeImmutable $on, int $limit, ?Invoice $after = null): array
    {
        $overdue = array_filter($this->all(), static fn (Invoice $invoice): bool => $invoice->daysOverdue($on) > 0 && (!$after instanceof Invoice || self::byDueDate($invoice, $after) > 0));
        usort($overdue, self::byDueDate(...));

        return \array_slice($overdue, 0, $limit);
    }

    #[Override]
    public function remove(string $id): void
    {
        unset($this->documents[$id]);
    }

    public function reset(): void
    {
        $this->documents = [];
    }

    /**
     * Identifiers compare as text, as a database compares them: "10" comes before "9".
     */
    private static function byDueDate(Invoice $one, Invoice $other): int
    {
        $byDay = $one->dueOn() <=> $other->dueOn();

        return 0 === $byDay ? strcmp($one->id, $other->id) : $byDay;
    }

    /**
     * @return list<Invoice> by identifier
     */
    private function all(): array
    {
        ksort($this->documents, \SORT_STRING);

        return array_map(InvoiceDocument::decode(...), array_keys($this->documents), $this->documents);
    }
}
