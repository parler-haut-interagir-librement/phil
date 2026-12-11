<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit\Internal;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ExpenseSplit\Exception\InvalidGroup;
use Phil\Money\Money;

/**
 * The rules every part of a group shares: ids, texts, amounts and moments.
 *
 * @internal
 */
final class Rules
{
    /**
     * Ten billion dollars in cents: ten thousand expenses and as many settlements of that size still add up inside the
     * native integer, so no total of a group overflows.
     */
    public const int MAX_MINOR_UNITS = 1_000_000_000_000;

    /**
     * An id as an application gives it, a UUID or a number among them: ASCII letters, digits, `-` and `_`, 1 to 64
     * characters, starting with a letter or a digit.
     *
     * @throws InvalidGroup when the id breaks the rule
     */
    public static function id(string $id, string $what): string
    {
        if (1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,63}$/D', $id)) {
            throw InvalidGroup::because(\sprintf('the id of %s, "%s", is not 1 to 64 letters, digits, "-" or "_"', $what, $id));
        }

        return $id;
    }

    /**
     * A text on one line: runs of white space become one space and the ends are trimmed.
     *
     * @throws InvalidGroup when the text is not UTF-8, holds a control character, is empty, or is longer than its
     *                      maximum
     */
    public static function text(string $text, string $what, int $maximum): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw InvalidGroup::because(\sprintf('%s is not UTF-8', $what));
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if (1 === preg_match('/\p{Cc}/u', $text)) {
            throw InvalidGroup::because(\sprintf('%s holds a control character', $what));
        }

        if ('' === $text) {
            throw InvalidGroup::because(\sprintf('%s is empty', $what));
        }

        if (mb_strlen($text) > $maximum) {
            throw InvalidGroup::because(\sprintf('%s is longer than %d characters', $what, $maximum));
        }

        return $text;
    }

    /**
     * @throws InvalidGroup when the amount is zero, negative or above `MAX_MINOR_UNITS`
     */
    public static function amount(Money $amount, string $what): Money
    {
        if (!$amount->isPositive() || $amount->minorUnits > self::MAX_MINOR_UNITS) {
            throw InvalidGroup::because(\sprintf('%s, %s %s, is not above zero and at most %d units', $what, $amount->toDecimal(), $amount->currency->code, self::MAX_MINOR_UNITS));
        }

        return $amount;
    }

    /**
     * A moment in UTC to the second, as it is stored: a moment read back compares equal to the one written.
     */
    public static function moment(DateTimeImmutable $moment): DateTimeImmutable
    {
        $utc = $moment->setTimezone(new DateTimeZone('UTC'));

        return $utc->setTime((int) $utc->format('G'), (int) $utc->format('i'), (int) $utc->format('s'));
    }

    /**
     * The calendar day the moment falls on where it was given, at midnight UTC: an expense paid late in the evening
     * in Montréal stays on that day.
     */
    public static function day(DateTimeImmutable $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment->format('Y-m-d'), new DateTimeZone('UTC'));
    }
}
