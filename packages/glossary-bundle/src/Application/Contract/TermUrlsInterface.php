<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Application\Contract;

use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;

/**
 * The address of a term on the glossary page, its anchor included, or null when the application shows no glossary page:
 * the term is then marked without a link. An address is a path (`/glossary#isbn`), a fragment (`#isbn`) or an absolute
 * `http` or `https` address; anything else is dropped by the linker.
 */
interface TermUrlsInterface
{
    public function url(GlossaryEntry $entry, GlossaryScope $scope): ?string;
}
