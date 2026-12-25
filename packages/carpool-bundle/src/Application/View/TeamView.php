<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Application\View;

/**
 * The carpool of an event as its team reads it: who waits for a ride, and the rides still to leave, without their
 * meeting points nor their passengers.
 */
final readonly class TeamView
{
    /**
     * @param list<WaitingLine> $waiting a page of the people waiting, who came first first
     * @param int               $total   everyone waiting
     * @param list<RideCard>    $rides
     */
    public function __construct(
        public array $waiting,
        public int $page,
        public int $pages,
        public int $total,
        public array $rides,
    ) {
    }
}
