<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Application\Contract;

use Phil\EditorialCalendar\PlannedItem;

/**
 * Who sees the calendar, who plans, who publishes, and who is there.
 *
 * What is scheduled goes out alone at its moment: an item scheduled or published, and a batch that holds one, are
 * changed only by who may publish.
 */
interface CalendarAccess
{
    public function mayView(): bool;

    /**
     * @param PlannedItem|null $item the item to change, or a new one as it would be saved; null to open the form of a new
     *                               one
     */
    public function mayPlan(?PlannedItem $item = null): bool;

    /**
     * Whether who is there may schedule or publish an item, and change it once it is scheduled or published.
     */
    public function mayPublish(PlannedItem $item): bool;

    /**
     * Whether an account may still see the calendar, asked without a session, each time its secret address is read.
     */
    public function mayFollow(string $person): bool;

    /**
     * The identifier of the account signed in, which its secret address is kept under.
     */
    public function person(): ?string;
}
