<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Domain\Contract;

use Phil\ConventionBundle\Domain\ValueObject\Session;

/**
 * Where the sessions are published, told of one that is cancelled: `ProgrammeCalendar` marks its event cancelled, for a
 * subscribed calendar to say so instead of keeping the event it holds.
 */
interface PublishedSessions
{
    /**
     * Called within the transaction that removes the session, before it does: throwing keeps the session.
     */
    public function cancel(Session $session): void;
}
