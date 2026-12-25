<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Application\Contract;

use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;

/**
 * What the member signed in may do in the carpool of an event. The pages ask; the services do not.
 */
interface EventAccess
{
    /**
     * Whether they read the rides, offer one and ask for seats: usually, whether they are registered to the event.
     */
    public function takesPart(CarpoolEvent $event, string $member): bool;

    /**
     * Whether they are of the team of the event, which reads who waits for a ride and offers them places.
     */
    public function isTeam(CarpoolEvent $event, string $member): bool;
}
