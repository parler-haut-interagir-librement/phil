<?php

declare(strict_types=1);

namespace Phil\Availability;

use Phil\Availability\Contract\AbsenceBook;
use Phil\Reservation\Interval;

/**
 * Finds who takes a booking asked of a resource that is away: the one its absence forwards to, or, when that one is
 * away too, the next. It reads absences only: whether the resource found is open and free is up to its `Bookable`.
 */
final readonly class Forwarder
{
    /** The most resources a request is forwarded to, one after the other. */
    public const int MAX_STEPS = 10;

    public function __construct(
        private AbsenceBook $absences,
    ) {
    }

    /**
     * An absence of a minute within the span is enough to forward it whole. Of several absences, the first that
     * forwards is followed. A chain that comes back to a resource already asked, or is too long, leads to nobody.
     */
    public function answer(string $resourceId, Interval $interval): ForwardAnswer
    {
        $own = $this->during($resourceId, $interval);
        $path = [$resourceId];
        $current = $resourceId;
        $absences = $own;

        while ([] !== $absences) {
            $current = array_find($absences, static fn (Absence $absence): bool => null !== $absence->forwardTo)?->forwardTo;

            if (null === $current || \in_array($current, $path, true) || \count($path) > self::MAX_STEPS) {
                return new ForwardAnswer($resourceId, null, $own, $path);
            }

            $path[] = $current;
            $absences = $this->during($current, $interval);
        }

        return new ForwardAnswer($resourceId, $current, $own, $path);
    }

    /**
     * @return list<Absence> by start
     */
    private function during(string $resourceId, Interval $interval): array
    {
        return new AbsenceList(...$this->absences->during($resourceId, $interval))->during($resourceId, $interval);
    }
}
