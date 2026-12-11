<?php

declare(strict_types=1);

namespace Phil\MealPlanning\Internal;

use DateTimeImmutable;
use DateTimeZone;
use Phil\MealPlanning\Exception\InvalidMealPlan;

/**
 * The rules every part of a plan shares: ids, texts, days and lists of ids.
 *
 * @internal
 */
final class Rules
{
    /**
     * An id as an application gives it, a UUID or a number among them: ASCII letters, digits, `-` and `_`, 1 to 64
     * characters, starting with a letter or a digit. A guest is named by the application's opaque id, never by a name
     * or an e-mail address, which the kitchen has no use for.
     *
     * @return non-empty-string
     *
     * @throws InvalidMealPlan when the id breaks the rule
     */
    public static function id(string $id, string $what): string
    {
        if (1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,63}$/D', $id)) {
            throw InvalidMealPlan::because(\sprintf('the id of %s, "%s", is not 1 to 64 letters, digits, "-" or "_"', $what, $id));
        }

        return $id;
    }

    /**
     * A text on one line: runs of white space become one space and the ends are trimmed.
     *
     * @return non-empty-string
     *
     * @throws InvalidMealPlan when the text is not UTF-8, holds a control character, is empty, or is longer than its
     *                         maximum
     */
    public static function text(string $text, string $what, int $maximum): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw InvalidMealPlan::because(\sprintf('%s is not UTF-8', $what));
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if (1 === preg_match('/\p{Cc}/u', $text)) {
            throw InvalidMealPlan::because(\sprintf('%s holds a control character', $what));
        }

        if ('' === $text) {
            throw InvalidMealPlan::because(\sprintf('%s is empty', $what));
        }

        if (mb_strlen($text) > $maximum) {
            throw InvalidMealPlan::because(\sprintf('%s is longer than %d characters', $what, $maximum));
        }

        return $text;
    }

    /**
     * The calendar day the moment falls on where it was given, at midnight UTC: a meal or an end given late in the
     * evening in Montréal stays on that day.
     */
    public static function day(DateTimeImmutable $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment->format('Y-m-d'), new DateTimeZone('UTC'));
    }

    /**
     * Ids checked one by one, each once, at most a number of them.
     *
     * @param list<string> $ids
     *
     * @return list<non-empty-string>
     *
     * @throws InvalidMealPlan
     */
    public static function ids(array $ids, string $what, int $maximum): array
    {
        if (\count($ids) > $maximum) {
            throw InvalidMealPlan::because(\sprintf('more than %d %s', $maximum, $what));
        }

        $checked = [];

        foreach ($ids as $id) {
            $id = self::id($id, $what);

            if (\in_array($id, $checked, true)) {
                throw InvalidMealPlan::because(\sprintf('"%s" is among the %s twice', $id, $what));
            }

            $checked[] = $id;
        }

        return $checked;
    }
}
