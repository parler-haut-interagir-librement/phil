<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application;

/**
 * One peer's recognitions of one member on one day, annulled as serial voting.
 */
final readonly class SerialVote
{
    /**
     * @param string $day The day of the rules' time zone, as `Y-m-d`
     */
    public function __construct(
        public string $by,
        public string $member,
        public string $day,
        public int $recognitions,
    ) {
    }
}
