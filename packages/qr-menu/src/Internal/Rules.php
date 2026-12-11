<?php

declare(strict_types=1);

namespace Phil\QrMenu\Internal;

use Phil\Money\Money;
use Phil\QrMenu\Exception\InvalidMenu;

/**
 * The rules every part of a menu shares: ids, texts and prices.
 *
 * @internal
 */
final class Rules
{
    /**
     * An id as it goes in an address, an HTML id and a stored menu: lower-case ASCII letters, digits, `-` and `_`,
     * 1 to 64 characters, starting with a letter or a digit.
     *
     * @throws InvalidMenu when the id breaks the rule
     */
    public static function id(string $id, string $what): string
    {
        if (1 !== preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D', $id)) {
            throw InvalidMenu::because(\sprintf('the id of %s, "%s", is not 1 to 64 lower-case letters, digits, "-" or "_"', $what, $id));
        }

        return $id;
    }

    /**
     * A text on one line: runs of white space, line breaks included, become one space, and the ends are trimmed.
     *
     * @throws InvalidMenu when the text is not UTF-8, holds a control character, is empty where it may not be, or
     *                     is longer than its maximum
     */
    public static function text(string $text, string $what, int $maximum, bool $optional = false): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw InvalidMenu::because(\sprintf('%s is not UTF-8', $what));
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if (1 === preg_match('/\p{Cc}/u', $text)) {
            throw InvalidMenu::because(\sprintf('%s holds a control character', $what));
        }

        if ('' === $text && !$optional) {
            throw InvalidMenu::because(\sprintf('%s is empty', $what));
        }

        if (mb_strlen($text) > $maximum) {
            throw InvalidMenu::because(\sprintf('%s is longer than %d characters', $what, $maximum));
        }

        return $text;
    }

    /**
     * @throws InvalidMenu when the price is negative
     */
    public static function price(Money $price, string $what): Money
    {
        if ($price->isNegative()) {
            throw InvalidMenu::because(\sprintf('the price of %s is negative', $what));
        }

        return $price;
    }
}
