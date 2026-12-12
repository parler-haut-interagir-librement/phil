<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Application\Contract;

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
}
