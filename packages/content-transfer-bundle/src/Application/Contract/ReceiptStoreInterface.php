<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Application\Contract;

use DateTimeImmutable;
use Phil\ContentTransferBundle\Application\Receipt;

/**
 * The packages the target site received, each with its JSON document until it is imported.
 */
interface ReceiptStoreInterface
{
    public function add(Receipt $receipt, string $package): void;

    public function find(string $id): ?Receipt;

    /**
     * The JSON document received; null when there is no such receipt, or when its package was released.
     */
    public function package(string $id): ?string;

    /**
     * Records the import of a receipt already added, and lets its package go when `$releasePackage` is true.
     */
    public function markImported(Receipt $receipt, bool $releasePackage): void;

    /**
     * @param positive-int $limit
     *
     * @return list<Receipt> the most recent first
     */
    public function recent(int $limit): array;

    /**
     * When the package exported last among those imported from a site was exported; null when none was imported.
     */
    public function lastExportImported(string $origin): ?DateTimeImmutable;

    /**
     * Deletes the packages and the receipts whose import, or whose reception when they never were imported, is before
     * an instant. Of each site, the receipt imported with the last export stays, without its package: it holds nothing
     * of the content, and `lastExportImported()` still answers.
     *
     * @return int the receipts deleted
     */
    public function purge(DateTimeImmutable $before): int;
}
