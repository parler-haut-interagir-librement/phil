<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Domain\Event;

use Phil\EditorialCalendar\PlannedItem;

/**
 * An item is deleted from the calendar; its content stays.
 */
final readonly class ItemRemoved
{
    public function __construct(
        public PlannedItem $item,
    ) {
    }
}
