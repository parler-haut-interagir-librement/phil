<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Application\Contract;

/**
 * Who took part in an event, and so may add to its album when it takes the contributions of its participants.
 */
interface EventParticipants
{
    public function participates(string $eventId, string $member): bool;
}
