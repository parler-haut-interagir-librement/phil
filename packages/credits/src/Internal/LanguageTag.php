<?php

declare(strict_types=1);

namespace Phil\Credits\Internal;

/**
 * The language tags of the texts, in the case BCP 47 recommends: `fr_ca` is `fr-CA`.
 *
 * @internal
 */
final class LanguageTag
{
    /**
     * The tag, or `null` when the text is not a language followed by up to three subtags.
     */
    public static function normalize(string $tag): ?string
    {
        $tag = strtolower(str_replace('_', '-', $tag));

        if (1 !== preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8}){0,3}$/D', $tag)) {
            return null;
        }

        $subtags = explode('-', $tag);
        $language = array_shift($subtags);

        return implode('-', [$language, ...array_map(static fn (string $subtag): string => match (1) {
            preg_match('/^[a-z]{2}$/', $subtag) => strtoupper($subtag),
            preg_match('/^[a-z]{4}$/', $subtag) => ucfirst($subtag),
            default => $subtag,
        }, $subtags)]);
    }
}
