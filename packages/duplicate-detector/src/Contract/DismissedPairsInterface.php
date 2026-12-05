<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Contract;

/**
 * The pairs a person said are not duplicates: never proposed again, whatever their score. The order of the two
 * identifiers does not matter.
 */
interface DismissedPairsInterface
{
    public function isDismissed(string $left, string $right): bool;

    public function dismiss(string $left, string $right): void;

    public function restore(string $left, string $right): void;

    /**
     * Forgets every pair of a record: after it was merged or erased.
     */
    public function forget(string $record): void;
}
