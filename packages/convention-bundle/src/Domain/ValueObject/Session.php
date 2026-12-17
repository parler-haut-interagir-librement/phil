<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Domain\ValueObject;

use Phil\ConventionBundle\Domain\Exception\InvalidProgramme;

/**
 * A session of the programme: a game run in a slot, in a room, at one or more tables of the same number of seats.
 *
 * A table plays from its minimum of players and takes up to its maximum; its game master does not take a seat. A session
 * with a fee sells its seats; one imported keeps the reference of its source, so that the next import finds it.
 */
final readonly class Session
{
    /** The most seats at a table. */
    public const int MAX_SEATS = 100;

    /** The longest reference of a source: `tabletop.events:` and the source's own identifier. */
    public const int MAX_SOURCE = 100;

    /** @var non-empty-string */
    public string $id;

    /** @var non-empty-string */
    public string $title;

    /** @var non-empty-string */
    public string $slot;

    /** @var non-empty-string */
    public string $room;

    /** @var non-empty-string|null */
    public ?string $language;

    /** @var non-empty-string|null */
    public ?string $calendarEvent;

    /** @var non-empty-string|null */
    public ?string $source;

    /**
     * @param string      $slot          the identifier of its slot
     * @param string      $room          the identifier of its room
     * @param int         $tables        how many tables run it, 1 to the room's
     * @param int         $minSeats      the players a table needs to play, 1 or more
     * @param int         $maxSeats      the players a table takes, from the minimum to 100
     * @param string|null $language      the language it is run in, a BCP 47 tag: `fr`, `en-CA`
     * @param string|null $calendarEvent the identifier of the calendar's event it is published as
     * @param Fee|null    $fee           what a seat costs; null when it is free
     * @param string|null $source        where it was imported from, 1 to 100 bytes
     */
    public function __construct(
        string $id,
        string $title,
        string $slot,
        string $room,
        public int $tables = 1,
        public int $minSeats = 1,
        public int $maxSeats = 6,
        ?string $language = null,
        ?string $calendarEvent = null,
        public ?Fee $fee = null,
        ?string $source = null,
    ) {
        $this->id = Text::id($id, 'a session');
        $this->title = Text::name($title, 200, 'title of a session');
        $this->slot = Text::id($slot, 'a slot');
        $this->room = Text::id($room, 'a room');
        $this->calendarEvent = null === $calendarEvent ? null : Text::id($calendarEvent, 'a calendar event');

        if ($tables < 1 || $tables > Room::MAX_TABLES) {
            throw InvalidProgramme::because(\sprintf('A session runs at 1 to %d tables, not %d.', Room::MAX_TABLES, $tables));
        }

        if ($minSeats < 1 || $maxSeats < $minSeats || $maxSeats > self::MAX_SEATS) {
            throw InvalidProgramme::because(\sprintf('A table takes at least one player, at most %d, and no fewer than its minimum: %d to %d is refused.', self::MAX_SEATS, $minSeats, $maxSeats));
        }

        if (null !== $language && 1 !== preg_match('/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8}){0,3}$/D', $language)) {
            throw InvalidProgramme::because('The language of a session is a BCP 47 tag, such as "fr" or "en-CA".');
        }

        if (null !== $source && ('' === $source || \strlen($source) > self::MAX_SOURCE)) {
            throw InvalidProgramme::because(\sprintf('The source of a session is 1 to %d bytes long.', self::MAX_SOURCE));
        }

        $this->language = $language;
        $this->source = $source;
    }

    public function isPaid(): bool
    {
        return $this->fee instanceof Fee;
    }

    /**
     * The seats of all its tables.
     */
    public function seats(): int
    {
        return $this->tables * $this->maxSeats;
    }

    /**
     * The same session, published as the calendar's event, or no longer published.
     */
    public function publishedAs(?string $calendarEvent): self
    {
        return new self($this->id, $this->title, $this->slot, $this->room, $this->tables, $this->minSeats, $this->maxSeats, $this->language, $calendarEvent, $this->fee, $this->source);
    }
}
