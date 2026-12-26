<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Application\Contract;

use Phil\EditorialCalendar\PlannedItem;

/**
 * Publishes the content of an item for real. It is called inside the transaction that marks the item published: an
 * exception undoes the item and, with it, its whole batch. What it does outside the database — a file, a message, a
 * request to another site — is not undone.
 */
interface ContentPublisher
{
    public function publish(PlannedItem $item): void;
}
