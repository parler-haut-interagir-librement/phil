<?php

declare(strict_types=1);

namespace Phil\ContentTransfer;

/**
 * What the target site receives to create or update one record: the item as the source site gave it, its fields with
 * the links rewritten to the target site, the identifier on the target site of each item it points to — null for one
 * not there, or not created yet —, and the bytes of its media file.
 */
final readonly class Incoming
{
    /**
     * @param array<string, mixed>       $fields     the item's fields, links rewritten
     * @param array<string, string|null> $references the identifier on the target site of each reference, by its key
     */
    public function __construct(
        public Item $item,
        public array $fields,
        public array $references,
        public ?string $bytes,
    ) {
    }

    /**
     * The identifier on the target site of an item this one points to, or null.
     */
    public function targetOf(ItemRef $ref): ?string
    {
        return $this->references[$ref->key()] ?? null;
    }
}
