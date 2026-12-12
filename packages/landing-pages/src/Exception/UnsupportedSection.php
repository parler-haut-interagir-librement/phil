<?php

declare(strict_types=1);

namespace Phil\LandingPages\Exception;

use LogicException;
use Phil\LandingPages\Section\Section;

/**
 * An application's own section reached the package's JSON format or renderer, which know only their own sections.
 */
final class UnsupportedSection extends LogicException implements LandingPagesException
{
    public static function for(Section $section): self
    {
        return new self(\sprintf('The section %s is not one of the package: write and render it with your own code.', $section::class));
    }
}
