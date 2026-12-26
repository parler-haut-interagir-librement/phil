<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Domain\Event;

use Phil\EditorialCalendar\PlannedItem;

/**
 * An item is in the calendar.
 */
final readonly class ItemPlanned
{
    public function __construct(
        public PlannedItem $item,
    ) {
    }
}
