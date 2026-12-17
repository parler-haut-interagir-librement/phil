<?php

declare(strict_types=1);

namespace Phil\ContentTransfer\Contract;

use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;

/**
 * The site that gives, implemented by the application: it reads its own records as items, with their references, and
 * the bytes of their media files. Only what the member exporting may read: the library exports what it is given.
 */
interface SourceSiteInterface
{
    /**
     * The item, or null when the site has none it may give.
     */
    public function load(ItemRef $ref): ?Item;

    /**
     * The bytes of an item's media file, read no further than `$maxBytes`, the size the file declares: a file grown
     * longer since stays out of memory, and its bytes cut short are refused by their SHA-256.
     */
    public function bytesOf(Item $item, int $maxBytes): string;
}
