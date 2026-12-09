<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Contract;

use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ItemView;

/**
 * How the application shows an item in an export: its label and the address of its page, or null when the item is gone
 * or the export may not show it, and the entry is left out.
 */
interface ItemPresenterInterface
{
    public function present(ItemRef $item): ?ItemView;
}
