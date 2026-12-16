<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Tests\Fixture;

use Override;
use Phil\ContentTransfer\Contract\SourceSiteInterface;
use Phil\ContentTransfer\Contract\TargetSiteInterface;
use Phil\ContentTransfer\Incoming;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;

/**
 * A site in memory, source and target at once: the items it gives, and the records it writes, numbered `r1`, `r2`… at
 * `https://target.example/<kind>/<id>`, found by their field `handle`.
 */
final class MemorySite implements SourceSiteInterface, TargetSiteInterface
{
    /** @var array<string, Item> */
    private array $items = [];

    /** @var array<string, string> */
    private array $bytes = [];

    /** @var array<string, array<string, array<string, mixed>>> by kind then identifier, the fields written */
    public array $records = [];

    /** @var array<string, string> by "kind:handle" */
    private array $handles = [];

    private int $next = 0;

    public function give(Item $item, ?string $bytes = null): void
    {
        $this->items[$item->ref->key()] = $item;

        if (null !== $bytes) {
            $this->bytes[$item->ref->key()] = $bytes;
        }
    }

    public function has(string $kind, string $id, string $handle): void
    {
        $this->records[$kind][$id] = [];
        $this->handles[$kind.':'.$handle] = $id;
    }

    #[Override]
    public function load(ItemRef $ref): ?Item
    {
        return $this->items[$ref->key()] ?? null;
    }

    #[Override]
    public function bytesOf(Item $item, int $maxBytes): string
    {
        return substr($this->bytes[$item->ref->key()] ?? '', 0, $maxBytes);
    }

    #[Override]
    public function exists(string $kind, string $targetId): bool
    {
        return isset($this->records[$kind][$targetId]);
    }

    #[Override]
    public function find(Item $item): ?string
    {
        $handle = $item->fields['handle'] ?? null;

        return \is_string($handle) ? ($this->handles[$item->ref->kind.':'.$handle] ?? null) : null;
    }

    #[Override]
    public function create(Incoming $incoming): string
    {
        $id = 'r'.++$this->next;
        $this->records[$incoming->item->ref->kind][$id] = $incoming->fields;

        return $id;
    }

    #[Override]
    public function update(string $targetId, Incoming $incoming): void
    {
        $this->records[$incoming->item->ref->kind][$targetId] = $incoming->fields;
    }

    #[Override]
    public function addressOf(string $kind, string $targetId): string
    {
        return 'https://target.example/'.$kind.'/'.$targetId;
    }
}
