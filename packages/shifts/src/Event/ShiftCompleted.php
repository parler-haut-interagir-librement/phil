<?php

declare(strict_types=1);

namespace Phil\Shifts\Event;

/**
 * A volunteer served a shift to its end: what a reward reads — tilttek/points grants points by the weighted minutes.
 * The minutes are those served, punched when the volunteer clocked in, else those the shift counts.
 */
final readonly class ShiftCompleted implements ShiftEvent
{
    public function __construct(
        public string $shiftId,
        public string $volunteerId,
        public int $minutes,
        public int $weightedMinutes,
    ) {
    }
}
