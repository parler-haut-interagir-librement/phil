<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Fixture;

use Override;
use Phil\ReceiptEmail\Application\Port\DonationReceiptNumbering;
use Phil\ReceiptEmail\Domain\Repository\DonationReceiptRepository;
use Phil\ReceiptEmail\Domain\ValueObject\DonationReceipt;
use RuntimeException;

/**
 * The numbering and the storage of the tax receipts, in memory: `2026-1`, `2026-2`….
 */
final class ReceiptBook implements DonationReceiptNumbering, DonationReceiptRepository
{
    /** @var array<string, DonationReceipt> */
    public array $receipts = [];

    public bool $isFull = false;

    private int $last = 0;

    #[Override]
    public function next(): string
    {
        return '2026-'.++$this->last;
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
            throw new RuntimeException('The book is full.');
        }

        $this->receipts[$receipt->serialNumber] = $receipt;
    }
}
