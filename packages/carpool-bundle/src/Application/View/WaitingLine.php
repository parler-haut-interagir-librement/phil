<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Application\View;

use DateTimeImmutable;
use Phil\CarpoolBundle\Domain\Enum\Direction;

/**
 * Someone who waits for a ride, as they read it themselves and as the team of the event does.
 */
final readonly class WaitingLine
{
    /**
     * @param string|null       $member   their name, when the application gives names
     * @param DateTimeImmutable $since    in the time zone of the event
     * @param string|null       $messages where to write to them
     * @param list<RideCard>    $rides    the rides with enough seats to propose, the nearest first; for the team only
     */
    public function __construct(
        public string $id,
        public Direction $direction,
        public ?string $member,
        public string $area,
        public int $seats,
        public DateTimeImmutable $since,
        public ?string $messages = null,
        public array $rides = [],
    ) {
    }
}
