<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Domain\Event;

use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendar\PlannedItem;

/**
 * An item went to another state, its publication included, alone or with its batch.
 */
final readonly class ItemStateChanged
{
    /**
     * @param PlannedItem $item the item in its new state
     */
    public function __construct(
        public PlannedItem $item,
        public ItemState $from,
    ) {
    }
}
