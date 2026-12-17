<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Domain\ValueObject;

use Phil\ConventionBundle\Domain\Exception\InvalidProgramme;

/**
 * A room of the convention and the tables it holds, placed at a venue of the calendar when it has one.
 */
final readonly class Room
{
    /** The most tables a room holds. */
    public const int MAX_TABLES = 500;

    /** @var non-empty-string */
    public string $id;

    /** @var non-empty-string */
    public string $name;

    /** @var non-empty-string|null */
    public ?string $venue;

    /**
     * @param int         $tables the tables the room holds, 1 to 500
     * @param string|null $venue  the identifier of the calendar's venue the room is in
     */
    public function __construct(
        string $id,
        string $name,
        public int $tables,
        ?string $venue = null,
    ) {
        $this->id = Text::id($id, 'a room');
        $this->name = Text::name($name, 200, 'name of a room');
        $this->venue = null === $venue ? null : Text::id($venue, 'a venue');

        if ($tables < 1 || $tables > self::MAX_TABLES) {
            throw InvalidProgramme::because(\sprintf('A room holds 1 to %d tables, not %d.', self::MAX_TABLES, $tables));
        }
    }
}
