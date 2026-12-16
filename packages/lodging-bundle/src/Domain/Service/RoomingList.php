<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain\Service;

use Phil\LodgingBundle\Domain\ValueObject\Bed;
use Phil\LodgingBundle\Domain\ValueObject\BedAssignment;
use Phil\LodgingBundle\Domain\ValueObject\CoordinatorRow;
use Phil\LodgingBundle\Domain\ValueObject\Room;
use Phil\LodgingBundle\Domain\ValueObject\RoomingRow;
use Phil\LodgingBundle\Domain\ValueObject\Stay;

/**
 * The two views of who sleeps where. Hosts and the hotel get the reduced one: room, bed, guest, nights. The lodging
 * coordinator gets the needs each room must meet too, and whether guests who asked each other are together; neither
 * view says who asked whom, nor why a need is there.
 *
 * Both list the beds in the order of the rooms, then of their beds, then of the arrivals; a room no longer listed comes
 * last, under its identifier.
 */
final readonly class RoomingList
{
    /**
     * @param list<Room>          $rooms
     * @param list<BedAssignment> $assignments
     *
     * @return list<RoomingRow>
     */
    public function forHosts(array $rooms, array $assignments): array
    {
        return array_map(fn (BedAssignment $assignment): RoomingRow => $this->row($rooms, $assignment), $this->sorted($rooms, $assignments));
    }

    /**
     * @param list<Room>          $rooms
     * @param list<BedAssignment> $assignments
     * @param list<Stay>          $stays
     *
     * @return list<CoordinatorRow>
     */
    public function forCoordinator(array $rooms, array $assignments, array $stays): array
    {
        return array_map(function (BedAssignment $assignment) use ($rooms, $assignments, $stays): CoordinatorRow {
            $stay = array_find($stays, static fn (Stay $stay): bool => $stay->guest === $assignment->guest);

            return new CoordinatorRow(
                $this->row($rooms, $assignment),
                $stay->needs ?? [],
                $stay instanceof Stay ? $this->together($stay, $assignment, $assignments, $stays) : null,
            );
        }, $this->sorted($rooms, $assignments));
    }

    /**
     * @param list<Room>          $rooms
     * @param list<BedAssignment> $assignments
     *
     * @return list<BedAssignment>
     */
    private function sorted(array $rooms, array $assignments): array
    {
        $keys = [];

        foreach ($assignments as $index => $assignment) {
            $roomPosition = array_find_key($rooms, static fn (Room $room): bool => $room->id === $assignment->room);
            $bedPosition = null === $roomPosition ? null : array_find_key($rooms[$roomPosition]->beds, static fn (Bed $bed): bool => $bed->id === $assignment->bed);
            $keys[$index] = [$roomPosition ?? \PHP_INT_MAX, $assignment->room, $bedPosition ?? \PHP_INT_MAX, $assignment->bed, $assignment->dates->arrivalDate(), $assignment->guest];
        }

        asort($keys);

        return array_map(static fn (int $index): BedAssignment => $assignments[$index], array_keys($keys));
    }

    /**
     * @param list<Room> $rooms
     */
    private function row(array $rooms, BedAssignment $assignment): RoomingRow
    {
        $room = array_find($rooms, static fn (Room $room): bool => $room->id === $assignment->room);

        return new RoomingRow(
            $assignment->room,
            $room->label ?? $assignment->room,
            $assignment->bed,
            $assignment->guest,
            $assignment->dates->arrivalDate(),
            $assignment->dates->departureDate(),
        );
    }

    /**
     * Whether every guest the stay and they asked each other sleeps in the same room on a night of the stay; null when
     * there is no such guest.
     *
     * @param list<BedAssignment> $assignments
     * @param list<Stay>          $stays
     */
    private function together(Stay $stay, BedAssignment $mine, array $assignments, array $stays): ?bool
    {
        $partners = array_filter($stays, static fn (Stay $other): bool => RoommateGroups::mutual($stay, $other));

        if ([] === $partners) {
            return null;
        }

        return array_all($partners, static fn (Stay $partner): bool => array_any(
            $assignments,
            static fn (BedAssignment $assignment): bool => $assignment->guest === $partner->guest
                && $assignment->room === $mine->room
                && $assignment->dates->overlaps($mine->dates),
        ));
    }
}
