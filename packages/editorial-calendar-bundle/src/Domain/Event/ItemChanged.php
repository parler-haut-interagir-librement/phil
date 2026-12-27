<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Domain\Event;

use Phil\EditorialCalendar\PlannedItem;

/**
 * An item has another title, content, author, moment or batch; its state is the same.
 */
final readonly class ItemChanged
{
    public function __construct(
        public PlannedItem $item,
    ) {
    }
}
