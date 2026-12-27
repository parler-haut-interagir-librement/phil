<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\RemainingLink;
use Phil\ContentTransfer\TransferPlan;

/**
 * What an import would do, before anything is written: a line per item, and the addresses that will still point to the
 * source site. `ArchiveImporter::import()` carries it out as it is: make it again if the target site may have changed.
 */
final readonly class ArchivePreview
{
    /**
     * @param list<PreviewLine>   $lines
     * @param list<RemainingLink> $remainingLinks
     * @param TransferPlan|null   $plan           null when every root of the archive is in error: nothing to import
     */
    public function __construct(
        public array $lines,
        public array $remainingLinks,
        public ?TransferPlan $plan,
        public Matches $matches,
    ) {
    }

    public function line(ItemRef $ref): ?PreviewLine
    {
        return array_find($this->lines, static fn (PreviewLine $line): bool => $line->ref->equals($ref));
    }

    /**
     * How many items end so, for a summary: "12 created, 3 updated, 2 in error".
     */
    public function count(Outcome $outcome): int
    {
        return \count($this->having($outcome));
    }

    /**
     * @return list<PreviewLine>
     */
    public function having(Outcome ...$outcomes): array
    {
        return array_values(array_filter($this->lines, static fn (PreviewLine $line): bool => \in_array($line->outcome, $outcomes, true)));
    }
}
