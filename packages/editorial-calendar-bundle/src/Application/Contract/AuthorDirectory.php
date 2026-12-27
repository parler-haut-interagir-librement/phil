<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Application\Contract;

use Phil\EditorialCalendar\AuthorId;

/**
 * The names of the authors.
 */
interface AuthorDirectory
{
    /**
     * The name shown for an author, or null when it is not known: the identifier is then shown.
     */
    public function name(AuthorId $author): ?string;

    /**
     * The authors to choose from, their names by identifier; empty to type an identifier instead.
     *
     * @return array<string, string>
     */
    public function choices(): array;
}
