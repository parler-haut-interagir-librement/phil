<?php

declare(strict_types=1);

namespace Phil\ContentTransfer\Tests\Unit\Fixture;

use Override;
use Phil\ContentTransfer\Contract\SourceSiteInterface;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;

/**
 * A source site in memory: the items given, and the bytes of their files.
 */
final class MemorySourceSite implements SourceSiteInterface
{
    /**
     * @var array<string, Item>
     */
    private array $items = [];

    /**
     * @var array<string, string>
     */
    private array $bytes = [];

    /**
     * @var list<string>
     */
    public array $loaded = [];

    /**
     * @var list<array{string, int}> the item and the bound of each read of bytes
     */
    public array $read = [];

    /** Whether the bound of a read is ignored, as a careless source site would. */
    public bool $unbounded = false;

    public function add(Item $item, ?string $bytes = null): void
    {
        $this->items[$item->ref->key()] = $item;

        if (null !== $bytes) {
            $this->bytes[$item->ref->key()] = $bytes;
        }
    }

    /**
     * Gives this item when another is asked for.
     */
    public function substitute(ItemRef $asked, Item $given): void
    {
        $this->items[$asked->key()] = $given;
    }

    #[Override]
    public function load(ItemRef $ref): ?Item
    {
        $this->loaded[] = $ref->key();

        return $this->items[$ref->key()] ?? null;
    }

    #[Override]
    public function bytesOf(Item $item, int $maxBytes): string
    {
        $this->read[] = [$item->ref->key(), $maxBytes];
        $bytes = $this->bytes[$item->ref->key()] ?? '';

        return $this->unbounded ? $bytes : substr($bytes, 0, $maxBytes);
    }
}
