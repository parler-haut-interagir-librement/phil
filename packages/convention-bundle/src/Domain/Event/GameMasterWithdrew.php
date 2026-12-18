<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Domain\Event;

/**
 * A game master left a table: the table stays, open to another game master, and its players are still seated. The
 * application warns them, or the organisers cancel the session.
 */
final readonly class GameMasterWithdrew
{
    /**
     * @param int          $table   the table left, from 1
     * @param list<string> $players the people seated at it, in the order they signed up
     */
    public function __construct(
        public string $session,
        public int $table,
        public string $gameMaster,
        public array $players,
    ) {
    }
}
