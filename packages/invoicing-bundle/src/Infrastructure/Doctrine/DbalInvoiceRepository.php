<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Override;
use Phil\InvoicingBundle\Domain\InvoiceStatus;
use Phil\InvoicingBundle\Domain\Model\Invoice;
use Phil\InvoicingBundle\Domain\Repository\InvoiceRepository;
use Phil\InvoicingBundle\Infrastructure\Storage\InvoiceDocument;
use UnexpectedValueException;

/**
 * The invoices in the table of InvoicingTables, through Doctrine DBAL. A save updates the row of the invoice and inserts
 * it when there is none.
 *
 * A save writes the whole invoice, over what another connection saved since it was read: a change starts from
 * `findForChange()`, in the transaction that saves it. SQLite has no lock for a row; it refuses the write of a
 * transaction whose read is outdated, and DbalTransactions runs it again.
 */
final readonly class DbalInvoiceRepository implements InvoiceRepository
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function save(Invoice $invoice): void
    {
        $columns = [
            'number' => $invoice->number(),
            'customer_reference' => $invoice->customer->reference,
            'status' => $invoice->status()->value,
            'due_on' => $invoice->dueOn()?->format('Y-m-d'),
            'document' => InvoiceDocument::encode($invoice),
        ];

        if (0 === $this->connection->update(InvoicingTables::INVOICES, $columns, ['id' => $invoice->id]) && !$this->find($invoice->id) instanceof Invoice) {
            $this->connection->insert(InvoicingTables::INVOICES, ['id' => $invoice->id] + $columns);
        }
    }

    #[Override]
    public function find(string $id): ?Invoice
    {
        return $this->one('id', $id);
    }

    #[Override]
    public function findForChange(string $id): ?Invoice
    {
        $query = $this->connection->createQueryBuilder()
            ->select('id', 'document')
            ->from(InvoicingTables::INVOICES)
            ->where('id = :id')
            ->setParameter('id', $id);

        if (!$this->connection->getDatabasePlatform() instanceof SQLitePlatform) {
            $query->forUpdate();
        }

        return $this->invoices($query->fetchAllAssociative())[0] ?? null;
    }

    #[Override]
    public function findByNumber(string $number): ?Invoice
    {
        return $this->one('number', $number);
    }

    #[Override]
    public function ofCustomer(string $reference): array
    {
        return $this->invoices($this->connection->fetchAllAssociative('SELECT id, document FROM '.InvoicingTables::INVOICES.' WHERE customer_reference = ? ORDER BY id', [$reference]));
    }

    #[Override]
    public function overdue(DateTimeImmutable $on, int $limit, ?Invoice $after = null): array
    {
        $query = $this->connection->createQueryBuilder()
            ->select('id', 'document')
            ->from(InvoicingTables::INVOICES)
            ->where('status = :open', 'due_on < :day')
            ->orderBy('due_on')
            ->addOrderBy('id')
            ->setParameter('open', InvoiceStatus::Open->value)
            ->setParameter('day', $on->format('Y-m-d'))
            ->setMaxResults($limit);

        if ($after instanceof Invoice) {
            $query->andWhere('due_on > :after_day OR (due_on = :after_day AND id > :after_id)')
                ->setParameter('after_day', $after->dueOn()?->format('Y-m-d'))
                ->setParameter('after_id', $after->id);
        }

        return $this->invoices($query->fetchAllAssociative());
    }

    #[Override]
    public function remove(string $id): void
    {
        $this->connection->delete(InvoicingTables::INVOICES, ['id' => $id]);
    }

    private function one(string $column, string $value): ?Invoice
    {
        return $this->invoices($this->connection->fetchAllAssociative('SELECT id, document FROM '.InvoicingTables::INVOICES.' WHERE '.$column.' = ?', [$value]))[0] ?? null;
    }

    /**
     * @param array<array<string, mixed>> $rows
     *
     * @return list<Invoice>
     */
    private function invoices(array $rows): array
    {
        $invoices = [];

        foreach ($rows as $row) {
            if (!\is_string($row['id'] ?? null) || !\is_string($row['document'] ?? null)) {
                throw new UnexpectedValueException('A row of the invoices has no identifier or no document.');
            }

            $invoices[] = InvoiceDocument::decode($row['id'], $row['document']);
        }

        return $invoices;
    }
}
