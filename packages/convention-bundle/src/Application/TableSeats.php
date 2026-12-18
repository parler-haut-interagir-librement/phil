<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Application;

/**
 * A table of a session as it stands: its game master, its players in the order they signed up, its free seats.
 */
final readonly class TableSeats
{
    /**
     * @param int          $number     from 1
     * @param string|null  $gameMaster the person running it, none yet
     * @param list<string> $players    the people seated, in the order they signed up
     * @param int          $free       the seats left
     * @param bool         $playable   whether it has its minimum of players
     */
    public function __construct(
        public int $number,
        public ?string $gameMaster,
        public array $players,
        public int $free,
        public bool $playable,
    ) {
    }
}
