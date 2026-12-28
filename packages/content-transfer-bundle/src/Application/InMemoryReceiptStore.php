<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Application;

use DateTimeImmutable;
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

    #[Override]
    public function lastExportImported(string $origin): ?DateTimeImmutable
    {
        return $this->lastImported($origin)?->exportedAt;
    }

    #[Override]
    public function purge(DateTimeImmutable $before): int
    {
        $old = array_filter($this->receipts, static fn (Receipt $receipt): bool => ($receipt->importedAt ?? $receipt->receivedAt) < $before);
        $this->packages = array_diff_key($this->packages, $old);
        $deleted = array_filter($old, fn (Receipt $receipt): bool => $receipt->id !== $this->lastImported($receipt->origin)?->id);
        $this->receipts = array_diff_key($this->receipts, $deleted);

        return \count($deleted);
    }

    private function lastImported(string $origin): ?Receipt
    {
        $last = null;

        foreach ($this->receipts as $receipt) {
            if ($receipt->origin === $origin && $receipt->isImported() && (!$last instanceof Receipt || [$receipt->exportedAt, $receipt->id] > [$last->exportedAt, $last->id])) {
                $last = $receipt;
            }
        }

        return $last;
    }
}
