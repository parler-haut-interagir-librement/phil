<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Screen;

use DateTimeImmutable;
use Phil\DigitalSignage\Announcement\Announcement;

/**
 * The announcements of the event, implemented by the application.
 */
interface AnnouncementSource
{
    /**
     * @return iterable<Announcement> at least those shown at $now or starting later
     */
    public function announcements(DateTimeImmutable $now): iterable;
}
