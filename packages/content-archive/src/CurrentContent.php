<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

/**
 * What the target site holds of an item it received before, as it would export it: its fields, with the addresses of the
 * target site, and the records it points to, by kind and identifier on the target site, `author:7`. Null references are
 * unknown: the item is then always updated.
 */
final readonly class CurrentContent
{
    /**
     * @param array<string, mixed> $fields
     * @param list<string>|null    $references
     */
    public function __construct(
        public array $fields,
        public ?array $references = null,
    ) {
    }
}
