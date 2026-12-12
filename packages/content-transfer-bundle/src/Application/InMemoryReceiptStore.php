<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Application;

use Override;
use Phil\ContentTransferBundle\Application\Contract\ReceiptStoreInterface;

/**
 * The receipts in memory, for tests and for an application that imports in the request that receives.
 */
final class InMemoryReceiptStore implements ReceiptStoreInterface
{
    /** @var array<string, Receipt> */
    private array $receipts = [];

    /** @var array<string, string> */
    private array $packages = [];

    #[Override]
    public function add(Receipt $receipt, string $package): void
    {
        $this->receipts[$receipt->id] = $receipt;
        $this->packages[$receipt->id] = $package;
    }

    #[Override]
    public function find(string $id): ?Receipt
    {
        return $this->receipts[$id] ?? null;
    }

    #[Override]
    public function package(string $id): ?string
    {
        return $this->packages[$id] ?? null;
    }

    #[Override]
    public function markImported(Receipt $receipt, bool $releasePackage): void
    {
        if (!isset($this->receipts[$receipt->id])) {
            return;
        }

        $this->receipts[$receipt->id] = $receipt;

        if ($releasePackage) {
            unset($this->packages[$receipt->id]);
        }
    }

    #[Override]
    public function recent(int $limit): array
    {
        $receipts = $this->receipts;
        // Identifiers are ULIDs: their order is the order of reception.
        krsort($receipts, \SORT_STRING);

        return \array_slice(array_values($receipts), 0, $limit);
    }
}
