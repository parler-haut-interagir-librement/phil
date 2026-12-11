<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Programme;

use DateTimeImmutable;

/**
 * The "now and next" of each room: the talk under way, the one started last when two overlap, and the next to start.
 */
final class NowAndNext
{
    /**
     * @param list<string> $rooms the rooms shown, in this order; every room of the programme when empty
     *
     * @return list<RoomNow>
     */
    public static function of(Programme $programme, DateTimeImmutable $now, array $rooms = []): array
    {
        $boards = [];

        foreach ([] === $rooms ? $programme->rooms : $rooms as $room) {
            $current = null;
            $next = null;

            foreach ($programme->inRoom($room) as $talk) {
                if ($talk->isOnAt($now)) {
                    $current = $talk;
                } elseif ($talk->startsAt > $now) {
                    $next = $talk;

                    break;
                }
            }

            $boards[] = new RoomNow($room, $current, $next);
        }

        return $boards;
    }
}
