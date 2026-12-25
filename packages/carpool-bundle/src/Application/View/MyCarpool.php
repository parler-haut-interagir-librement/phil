<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Application\View;

/**
 * What a member has in the carpool of an event.
 */
final readonly class MyCarpool
{
    /**
     * @param list<RideCard>     $rides    the rides they drive
     * @param array<string, int> $toAnswer the requests they have to answer, counted by ride
     * @param list<MySeat>       $seats
     * @param list<WaitingLine>  $waiting
     */
    public function __construct(
        public array $rides,
        public array $toAnswer,
        public array $seats,
        public array $waiting,
    ) {
    }
}
