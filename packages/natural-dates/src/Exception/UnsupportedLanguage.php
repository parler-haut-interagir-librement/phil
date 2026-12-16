<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Exception;

use InvalidArgumentException;

/**
 * A language tag the reader has no language for.
 */
final class UnsupportedLanguage extends InvalidArgumentException implements NaturalDatesException
{
    public function __construct(public readonly string $tag)
    {
        parent::__construct(\sprintf('No language reads the tag "%s".', $tag));
    }
}
