<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\TransferPackage;

/**
 * What an archive holds once read and checked: the package of its items and media, and the issues found. An item with a
 * blocking issue is in the package, and `ArchiveImporter` leaves it out of the import.
 */
final readonly class ReadArchive
{
    /**
     * @param list<Issue> $issues
     */
    public function __construct(
        public TransferPackage $package,
        public array $issues = [],
    ) {
    }

    /**
     * @return list<Issue>
     */
    public function issuesOf(ItemRef $ref): array
    {
        return array_values(array_filter($this->issues, static fn (Issue $issue): bool => $issue->ref->equals($ref)));
    }

    /**
     * The keys of the items in error, which the import leaves out with the items under them.
     *
     * @return array<string, true>
     */
    public function blocked(): array
    {
        $blocked = [];

        foreach ($this->issues as $issue) {
            if ($issue->code->blocks()) {
                $blocked[$issue->ref->key()] = true;
            }
        }

        return $blocked;
    }
}
