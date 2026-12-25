<?php

declare(strict_types=1);

namespace Phil\Credits\Exception;

use BackedEnum;
use InvalidArgumentException;

/**
 * A language without terms, or terms that leave a role, a group, a part or a use of AI without words.
 */
final class MissingTerms extends InvalidArgumentException implements CreditsException
{
    public static function forLocale(string $locale): self
    {
        return new self(\sprintf('There are no credits terms for the locale "%s": build a Terms with its words.', mb_scrub(mb_substr($locale, 0, 40))));
    }

    public static function forCase(string $language, BackedEnum $case): self
    {
        return new self(\sprintf('The credits terms in "%s" have no words for %s::%s.', $language, $case::class, $case->name));
    }
}
