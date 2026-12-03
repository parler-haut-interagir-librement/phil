<?php

declare(strict_types=1);

namespace Phil\TranslationMemory\Check;

use MessageFormatter;
use Phil\TranslationMemory\LanguageTag;

/**
 * The plural categories a language gives whole numbers, probed in the plural rules of ICU: those of 0 to 199, where
 * every rule on the last two digits shows, are needed; those that only powers of ten up to 10^15 reach are accepted.
 * `other` is always among both, as ICU asks of every plural.
 *
 * One message of a plural per probed number is formatted once per language; the categories of the 64 languages asked
 * last are kept, the same for every request.
 *
 * @internal
 */
final class PluralRules
{
    /** The languages whose categories stay known, at most. */
    public const int KNOWN_AT_MOST = 64;

    /** The plural categories of ICU, in the order they are given back. */
    private const array ALL = ['zero', 'one', 'two', 'few', 'many', 'other'];

    /** The whole numbers that decide the categories a language needs: 0 to 199. */
    private const int NEEDED_BELOW = 200;

    /** The lowest and highest powers of ten probed for the categories a language accepts. */
    private const int LOWEST_POWER = 3;

    private const int HIGHEST_POWER = 15;

    /** @var array<string, array{non-empty-list<string>, non-empty-list<string>}> */
    private static array $known = [];

    private function __construct()
    {
    }

    /**
     * The categories a language needs and those it accepts, each in the order `zero`, `one`, `two`, `few`, `many`,
     * `other`.
     *
     * @return array{non-empty-list<string>, non-empty-list<string>}
     */
    public static function of(LanguageTag $language): array
    {
        $tag = $language->value;

        if (isset(self::$known[$tag])) {
            return self::$known[$tag];
        }

        $taken = self::taken($tag);
        $categories = [
            self::ordered([...\array_slice($taken, 0, self::NEEDED_BELOW), 'other']),
            self::ordered([...$taken, 'other']),
        ];

        if (\count(self::$known) >= self::KNOWN_AT_MOST) {
            array_shift(self::$known);
        }

        return self::$known[$tag] = $categories;
    }

    /**
     * The category ICU gives each probed number in a language, from 0 to 199 then the powers of ten.
     *
     * @return list<string>
     */
    private static function taken(string $tag): array
    {
        $numbers = [...range(0, self::NEEDED_BELOW - 1), ...array_map(static fn (int $power): int => 10 ** $power, range(self::LOWEST_POWER, self::HIGHEST_POWER))];
        $cases = implode(' ', array_map(static fn (string $category): string => $category.' {'.$category.'}', self::ALL));
        $pattern = implode('|', array_map(static fn (int $index): string => '{'.$index.', plural, '.$cases.'}', array_keys($numbers)));
        $formatted = new MessageFormatter($tag, $pattern)->format($numbers);

        return false === $formatted ? [] : explode('|', $formatted);
    }

    /**
     * @param list<string> $categories
     *
     * @return non-empty-list<string>
     */
    private static function ordered(array $categories): array
    {
        $ordered = array_values(array_intersect(self::ALL, $categories));

        return [] === $ordered ? ['other'] : $ordered;
    }
}
