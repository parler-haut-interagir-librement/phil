<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\LodgingBundle\Domain\Exception\InvalidLodging;
use Phil\LodgingBundle\Domain\Identifier;

/**
 * Rooms a hotel holds for the event until a release date: from that date, the rooms of the block nobody sleeps in go
 * back to the hotel.
 */
final readonly class RoomBlock
{
    /** @var non-empty-string */
    public string $id;

    /** @var non-empty-list<non-empty-string> */
    public array $rooms;

    public DateTimeImmutable $releaseOn;

    /**
     * @param list<string> $rooms     the room identifiers of the block
     * @param string       $releaseOn the date the rooms not taken go back, `YYYY-MM-DD`
     *
     * @throws InvalidLodging
     */
    public function __construct(string $id, array $rooms, string $releaseOn)
    {
        $this->id = Identifier::check($id, 'block');

        if ([] === $rooms) {
            throw InvalidLodging::because(\sprintf('Block "%s" holds at least one room.', $id));
        }

        $checked = [];

        foreach ($rooms as $room) {
            $checked[] = Identifier::check($room, 'room');
        }

        if (\count(array_unique($checked)) !== \count($checked)) {
            throw InvalidLodging::because(\sprintf('Block "%s" names a room twice.', $id));
        }

        $this->rooms = $checked;
        $this->releaseOn = StayDates::date($releaseOn);
    }

    /**
     * The rooms that go back to the hotel on a day: on and after the release date, those no guest was given a bed in.
     *
     * @param list<BedAssignment> $assignments the beds given for the event
     * @param DateTimeImmutable   $today       read as a date in its own time zone
     *
     * @return list<non-empty-string>
     */
    public function released(array $assignments, DateTimeImmutable $today): array
    {
        if (StayDates::date($today->format('Y-m-d')) < $this->releaseOn) {
            return [];
        }

        $taken = array_map(static fn (BedAssignment $assignment): string => $assignment->room, $assignments);

        return array_values(array_diff($this->rooms, $taken));
    }
}
