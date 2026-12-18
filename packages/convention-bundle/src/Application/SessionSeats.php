<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Application;

use Phil\ConventionBundle\Domain\ValueObject\Session;
use Phil\ConventionBundle\Domain\ValueObject\SignUp;

/**
 * The seats of a session: each table, then the waiting list in the order it is served.
 */
final readonly class SessionSeats
{
    /**
     * @param list<TableSeats> $tables  by number
     * @param list<SignUp>     $waiting in the order they signed up
     */
    public function __construct(
        public Session $session,
        public array $tables,
        public array $waiting,
    ) {
    }

    /**
     * The seats left at all its tables.
     */
    public function free(): int
    {
        return array_sum(array_map(static fn (TableSeats $table): int => $table->free, $this->tables));
    }
}
