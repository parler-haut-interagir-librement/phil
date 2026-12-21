<?php

declare(strict_types=1);

namespace Phil\Shifts\Hours;

use DateTimeImmutable;
use Phil\Shifts\Event\ShiftCompleted;
use Phil\Shifts\Roster\Roster;

/**
 * The shifts completed: once a shift's window is over, one event for each volunteer who held a place on it, with the
 * minutes they served. Whoever dispatches them remembers which were, so that each is dispatched once.
 */
final class Completions
{
    private function __construct()
    {
    }

    /**
     * @param iterable<Punch> $punches the shift's; those of other shifts are left out
     *
     * @return list<ShiftCompleted> none before the end of the shift
     */
    public static function of(Roster $roster, iterable $punches, DateTimeImmutable $now): array
    {
        $shift = $roster->shift;

        if (!$shift->isOverAt($now)) {
            return [];
        }

        $byVolunteer = [];

        foreach ($punches as $punch) {
            if ($punch->shiftId === $shift->id) {
                $byVolunteer[$punch->volunteer][] = $punch;
            }
        }

        $completed = [];

        foreach ($roster->confirmed() as $place) {
            $minutes = isset($byVolunteer[$place->volunteer]) ? Punch::covered($byVolunteer[$place->volunteer]) : $shift->minutes;
            $completed[] = new ShiftCompleted($shift->id, $place->volunteer, $minutes, $shift->weigh($minutes));
        }

        return $completed;
    }
}
