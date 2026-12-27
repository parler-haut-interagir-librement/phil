<?php

declare(strict_types=1);

namespace Phil\LibraryBundle\Application;

use Phil\LibraryBundle\Domain\Contract\CopyRepository;
use Phil\LibraryBundle\Domain\Model\Copy;

/**
 * The copy a barcode typed or scanned names: the one that carries it exactly, else the one that carries it in capitals,
 * the same on every database, whatever its collation folds.
 */
final readonly class CopyLookup
{
    public function __construct(
        private CopyRepository $copies,
    ) {
    }

    public function find(string $barcode): ?Copy
    {
        foreach ([$barcode, strtoupper($barcode)] as $candidate) {
            $copy = $this->copies->byBarcode($candidate);

            if ($candidate === $copy?->barcode()) {
                return $copy;
            }
        }

        return null;
    }
}
