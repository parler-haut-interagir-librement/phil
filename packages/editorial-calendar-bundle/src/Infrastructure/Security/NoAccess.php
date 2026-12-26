<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Infrastructure\Security;

use Override;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Application\Contract\CalendarAccess;

/**
 * Nobody sees the calendar: what the bundle has without symfony/security-core and without an access of the application.
 */
final readonly class NoAccess implements CalendarAccess
{
    #[Override]
    public function mayView(): bool
    {
        return false;
    }

    #[Override]
    public function mayPlan(?PlannedItem $item = null): bool
    {
        return false;
    }

    #[Override]
    public function mayPublish(PlannedItem $item): bool
    {
        return false;
    }

    #[Override]
    public function mayFollow(string $person): bool
    {
        return false;
    }

    #[Override]
    public function person(): ?string
    {
        return null;
    }
}
