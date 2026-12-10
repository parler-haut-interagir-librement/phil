<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\MonitoringBundle\Domain\Exception\InvalidValue;

/**
 * The consecutive rounds of one check: how many failed or succeeded in a row, and since when its incident is open, if
 * it is. A failure resets the successes, a success the failures; an incident opens on the failure that reaches its
 * threshold and closes on the success that reaches its own, so that a check flapping between the two neither opens
 * nor closes one on a single round.
 */
final readonly class CheckStreak
{
    public function __construct(
        public int $failures = 0,
        public int $successes = 0,
        public ?DateTimeImmutable $incidentSince = null,
    ) {
        if ($failures < 0 || $successes < 0) {
            throw InvalidValue::because('A streak counts no less than 0 rounds.');
        }
    }

    /**
     * The streak once a round failed or succeeded at `$at`.
     */
    public function after(bool $failed, DateTimeImmutable $at, int $failuresToOpen, int $successesToClose): self
    {
        if ($failed) {
            $failures = $this->failures + 1;

            return new self($failures, 0, $this->incidentSince ?? ($failures >= $failuresToOpen ? $at : null));
        }

        $successes = $this->successes + 1;

        return new self(0, $successes, $successes >= $successesToClose ? null : $this->incidentSince);
    }
}
