<?php

declare(strict_types=1);

namespace Phil\ContentTransfer\Contract;

use Phil\ContentTransfer\Incoming;
use Phil\ContentTransfer\Item;

/**
 * The site that receives, implemented by the application: it finds, creates and updates its own records — pages,
 * media, authors, terms — from the items of a package, and gives their public addresses.
 *
 * Every identifier it gives is 1 to 191 bytes of printable UTF-8; the library refuses any other.
 */
interface TargetSiteInterface
{
    /**
     * Whether the record of this kind and identifier still exists: one the target site received before, then deleted,
     * is created again.
     */
    public function exists(string $kind, string $targetId): bool;

    /**
     * The target site's own record matching an item to attach, by what the application chooses: an author's handle, a
     * term's slug, a media file's SHA-256. Null when it has none.
     */
    public function find(Item $item): ?string;

    /**
     * Creates the record and gives its identifier. A reference not created yet is null: the library calls `update()`
     * once all are.
     */
    public function create(Incoming $incoming): string;

    public function update(string $targetId, Incoming $incoming): void;

    /**
     * The public address of the record, to which the links of the source site are rewritten; null when it has none,
     * and the links to it are reported.
     */
    public function addressOf(string $kind, string $targetId): ?string;
}
