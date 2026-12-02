<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Application\Contract;

use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;

/**
 * Where the linker and the pages read the entries of a glossary: the bundle's repository behind a cache by default, or
 * any source of the application — a configuration file, another table, a remote service.
 */
interface TermSourceInterface
{
    /**
     * The entries of a glossary in a locale, in any order.
     *
     * @return list<GlossaryEntry>
     */
    public function entries(GlossaryScope $scope): array;

    /**
     * Forgets what the source remembers of a scope, after one of its terms changed.
     */
    public function invalidate(GlossaryScope $scope): void;
}
