<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Infrastructure\Routing;

use Override;
use Phil\GlossaryBundle\Application\Contract\TermUrlsInterface;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;

/**
 * No glossary page: the terms are marked, never linked.
 */
final readonly class NoTermUrls implements TermUrlsInterface
{
    #[Override]
    public function url(GlossaryEntry $entry, GlossaryScope $scope): ?string
    {
        return null;
    }
}
