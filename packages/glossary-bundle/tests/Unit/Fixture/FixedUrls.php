<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Fixture;

use Override;
use Phil\GlossaryBundle\Application\Contract\TermUrlsInterface;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;

/**
 * The address of each term under a fixed page, `/<locale>/glossary#<slug>`, or the address given for every term.
 */
final readonly class FixedUrls implements TermUrlsInterface
{
    public function __construct(
        private ?string $url = null,
    ) {
    }

    #[Override]
    public function url(GlossaryEntry $entry, GlossaryScope $scope): string
    {
        return $this->url ?? '/'.$scope->locale.'/glossary#'.$entry->slug->value;
    }
}
