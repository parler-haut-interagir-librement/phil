<?php

declare(strict_types=1);

namespace Phil\Dictionary;

use Phil\Dictionary\Exception\InvalidLexicalData;

/**
 * A BCP 47 language tag, and the tags a lookup falls back to when the precise one has no data.
 */
final class LanguageTag
{
    /**
     * The tag first, then each shorter prefix, lowercased since BCP 47 tags ignore case: `fr-CA` gives `fr-ca`, `fr`.
     *
     * @return non-empty-list<string>
     *
     * @throws InvalidLexicalData for a tag that is not a language subtag followed by `-`-separated subtags
     */
    public static function fallbacks(string $tag): array
    {
        // The shape of BCP 47 (RFC 5646), not its registry: a site may hold data for a private-use tag.
        if (1 !== preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{1,8})*$/Di', $tag)) {
            throw InvalidLexicalData::because(\sprintf('A language is named by a BCP 47 tag, such as "fr" or "fr-CA"; got "%s".', $tag));
        }
        $tag = strtolower($tag);
        $tags = [$tag];
        while (false !== $end = strrpos($tag, '-')) {
            $tag = substr($tag, 0, $end);
            $tags[] = $tag;
        }

        return $tags;
    }
}
