<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Screen;

use DateTimeZone;
use Exception;
use Phil\DigitalSignage\Exception\InvalidSignage;
use Phil\DigitalSignage\Text;

/**
 * A screen of the event — the hall, the door of a room, the volunteers' desk —: its zones, the rooms it follows, the
 * time zone of its clock and how far ahead it looks for posts to fill.
 */
final readonly class Screen
{
    public const int MAX_LOOK_AHEAD_MINUTES = 720;

    public DateTimeZone $timeZone;

    /**
     * @param list<Zone>   $zones in the order they are drawn
     * @param list<string> $rooms the rooms of the programme it follows, in this order; every room when empty
     *
     * @throws InvalidSignage
     */
    public function __construct(
        public string $id,
        public string $title,
        public array $zones,
        public array $rooms = [],
        DateTimeZone|string $timeZone = 'UTC',
        public int $lookAheadMinutes = 60,
    ) {
        self::assertId($id);

        if (\in_array(Text::line($title, 200), [null, ''], true)) {
            throw InvalidSignage::because('A screen has a title of 200 characters at most.');
        }

        if ([] === $zones || \count(array_unique(array_map(static fn (Zone $zone): string => $zone->value, $zones))) !== \count($zones)) {
            throw InvalidSignage::because('A screen has at least one zone, each once.');
        }

        if (\count($rooms) > 50 || \count(array_unique($rooms)) !== \count($rooms) || \in_array('', $rooms, true)) {
            throw InvalidSignage::because('A screen follows 50 rooms at most, each named once.');
        }

        if ($lookAheadMinutes < 0 || $lookAheadMinutes > self::MAX_LOOK_AHEAD_MINUTES) {
            throw InvalidSignage::because('A screen looks from 0 to 720 minutes ahead.');
        }

        try {
            $this->timeZone = \is_string($timeZone) ? new DateTimeZone($timeZone) : $timeZone;
        } catch (Exception) {
            throw InvalidSignage::because('The time zone of a screen is a time zone name, such as America/Toronto.');
        }
    }

    /**
     * An identifier fits in a path and in a Mercure topic as it is: `hall`, `room-a`.
     *
     * @throws InvalidSignage
     */
    public static function assertId(string $id): void
    {
        if (1 !== preg_match('/^[a-z0-9][a-z0-9-]{0,63}$/D', $id)) {
            throw InvalidSignage::because('A screen identifier has 1 to 64 lowercase letters, digits and dashes, such as hall.');
        }
    }

    public function shows(Zone $zone): bool
    {
        return \in_array($zone, $this->zones, true);
    }
}
