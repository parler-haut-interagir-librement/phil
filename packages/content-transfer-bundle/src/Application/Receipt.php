<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Application;

use DateTimeImmutable;
use Phil\ContentTransfer\Action;
use Phil\ContentTransfer\TransferPackage;
use Phil\ContentTransfer\TransferReport;

/**
 * A package the target site received, kept until it is imported: where it came from, what it holds, and once imported,
 * what the import did.
 */
final readonly class Receipt
{
    /**
     * @param string|null        $source         the configured source site it was pulled from; null for a file
     * @param string             $sha256         of the package as received, in lowercase hexadecimal
     * @param array<string, int> $counts         by the value of each `Action`, the items the import gave it
     * @param int                $remainingLinks the links the import left pointing to the source site
     * @param bool               $allowLocalhost whether the package was read with its base addresses on localhost
     */
    public function __construct(
        public string $id,
        public string $origin,
        public ?string $source,
        public string $sha256,
        public DateTimeImmutable $exportedAt,
        public DateTimeImmutable $receivedAt,
        public int $items,
        public bool $allowLocalhost,
        public ?DateTimeImmutable $importedAt = null,
        public array $counts = [],
        public int $remainingLinks = 0,
    ) {
    }

    public static function of(string $id, TransferPackage $package, string $json, ?string $source, DateTimeImmutable $receivedAt, bool $allowLocalhost): self
    {
        return new self($id, $package->origin->id, $source, hash('sha256', $json), $package->exportedAt, $receivedAt, \count($package->items()), $allowLocalhost);
    }

    public function imported(DateTimeImmutable $at, TransferReport $report): self
    {
        $counts = [];

        foreach (Action::cases() as $action) {
            $count = $report->count($action);

            if (0 < $count) {
                $counts[$action->value] = $count;
            }
        }

        return new self($this->id, $this->origin, $this->source, $this->sha256, $this->exportedAt, $this->receivedAt, $this->items, $this->allowLocalhost, $at, $counts, \count($report->remainingLinks));
    }

    public function isImported(): bool
    {
        return $this->importedAt instanceof DateTimeImmutable;
    }
}
