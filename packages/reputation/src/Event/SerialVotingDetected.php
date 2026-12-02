<?php

declare(strict_types=1);

namespace Phil\Reputation\Event;

/**
 * Dispatched once a day for a pair, when one peer's recognitions of the same member reach the serial voting threshold
 * and the day's recognitions between them are annulled: the moment to warn the voter, never to sanction without a
 * person deciding.
 */
final readonly class SerialVotingDetected
{
    /**
     * @param string $day          The day of the rules' time zone, as `Y-m-d`
     * @param int    $recognitions How many recognitions were annulled
     */
    public function __construct(
        public string $by,
        public string $member,
        public string $day,
        public int $recognitions,
    ) {
    }
}
