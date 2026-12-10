<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Application\Netscape;

/**
 * What importing a file does, before anything is written, or what it did: each link with its outcome, and the lists
 * the import creates for the folders the member does not have yet.
 */
final readonly class ImportPreview
{
    /**
     * @param list<ImportRow> $rows
     * @param list<string>    $newLists
     */
    public function __construct(
        public array $rows,
        public array $newLists,
    ) {
    }

    public function count(ImportStatus $status): int
    {
        return \count(array_filter($this->rows, static fn (ImportRow $row): bool => $row->status === $status));
    }
}
