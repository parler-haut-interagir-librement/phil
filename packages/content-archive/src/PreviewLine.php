<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

use Phil\ContentTransfer\ItemRef;

/**
 * One item in the preview of an import.
 */
final readonly class PreviewLine
{
    /**
     * @param string            $title     empty when the archive does not hold the item, or holds no title
     * @param string|null       $targetId  the record on the target site, when it has one
     * @param list<FieldChange> $changes   what an update changes for a reader, when the target site gives its contents
     * @param list<Issue>       $issues
     * @param list<ItemRef>     $pointedBy for an item missing or absent, the imported items whose links will be broken
     * @param ItemRef|null      $heldBy    for an item held, the nearest item in error above it: the one to correct
     */
    public function __construct(
        public ItemRef $ref,
        public string $title,
        public Outcome $outcome,
        public ?string $targetId = null,
        public array $changes = [],
        public array $issues = [],
        public array $pointedBy = [],
        public ?ItemRef $heldBy = null,
    ) {
    }
}
