<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\Planning;

use Phil\Reservation\Booking;

/**
 * The time each room is taken, overlapping engagements merged as intervaltree's `merge_overlaps` does: a workshop
 * from 10:00 to 11:00 and a technician from 10:45 to 11:15 take the room 75 minutes, not 90. Two engagements that only
 * touch add up without a gap.
 */
final class RoomOccupancy
{
    /**
     * @param iterable<array-key, iterable<Booking>> $rooms the engagements of each room, by room
     *
     * @return list<RoomTime> in the rooms' order
     */
    public static function of(iterable $rooms): array
    {
        $times = [];

        foreach ($rooms as $room => $engagements) {
            $times[] = self::room((string) $room, iterator_to_array($engagements, false));
        }

        return $times;
    }

    /**
     * @param list<Booking> $engagements
     */
    private static function room(string $room, array $engagements): RoomTime
    {
        usort($engagements, static fn (Booking $one, Booking $other): int => $one->interval->from <=> $other->interval->from);
        $lengths = [];
        $merged = [];

        foreach ($engagements as $engagement) {
            $lengths[$engagement->id] = $engagement->interval->seconds();
            $last = array_key_last($merged);

            if (null !== $last && $engagement->interval->from <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $engagement->interval->until);
            } else {
                $merged[] = [$engagement->interval->from, $engagement->interval->until];
            }
        }

        $seconds = 0;

        foreach ($merged as [$from, $until]) {
            $seconds += $until - $from;
        }

        return new RoomTime($room, $seconds, $lengths);
    }
}
