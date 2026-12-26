<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Functional\App;

use Doctrine\DBAL\Connection;
use Override;
use Phil\DonationsBundle\Infrastructure\Doctrine\Rows;
use Phil\ReceiptEmail\Application\Port\DonationReceiptNumbering;
use Phil\ReceiptEmail\Domain\Repository\DonationReceiptRepository;
use Phil\ReceiptEmail\Domain\ValueObject\DonationReceipt;
use RuntimeException;

/**
 * What an application writes for phil/receipt-email: the numbers and the receipts, through the connection of the gifts.
 */
final class ReceiptTable implements DonationReceiptNumbering, DonationReceiptRepository
{
    public bool $isFull = false;

    /** @var array<string, DonationReceipt> */
    private array $receipts = [];

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function create(): void
    {
        $this->connection->executeStatement('CREATE TABLE receipt (serial INTEGER PRIMARY KEY)');
    }

    /**
     * @return list<int>
     */
    public function numbers(): array
    {
        return array_map(Rows::int(...), $this->connection->fetchFirstColumn('SELECT serial FROM receipt ORDER BY serial'));
    }

    #[Override]
    public function next(): string
    {
        $next = 1 + Rows::int($this->connection->fetchOne('SELECT COALESCE(MAX(serial), 0) FROM receipt'));
        $this->connection->insert('receipt', ['serial' => $next]);

        return '2026-'.$next;
    }

    #[Override]
    public function find(string $serialNumber): ?DonationReceipt
    {
        return $this->receipts[$serialNumber] ?? null;
    }

    #[Override]
    public function add(DonationReceipt $receipt): void
    {
        if ($this->isFull) {
            throw new RuntimeException('The disk is full.');
        }

        $this->receipts[$receipt->serialNumber] = $receipt;
    }
}
