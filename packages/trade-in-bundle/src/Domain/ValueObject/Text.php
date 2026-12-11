<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Domain\ValueObject;

use Phil\TradeInBundle\Domain\Exception\InvalidTradeIn;

/**
 * The checks shared by the texts of a trade-in.
 *
 * @internal
 */
final readonly class Text
{
    private function __construct()
    {
    }

    /**
     * A text of one line, trimmed, of 1 to `$length` characters and without control characters.
     */
    public static function printable(string $value, int $length, string $what): string
    {
        $value = trim($value);

        if ('' === $value || mb_strlen($value) > $length || 1 !== preg_match('/^[^\p{Cc}]*$/u', $value)) {
            throw InvalidTradeIn::because(\sprintf('%s holds 1 to %d characters, without control characters.', $what, $length));
        }

        return $value;
    }

    /**
     * An identifier of 1 to 64 visible ASCII characters: a SKU, a customer, a member of the staff.
     */
    public static function reference(string $value, string $what): string
    {
        if (1 !== preg_match('/^[\x21-\x7E]{1,64}$/D', $value)) {
            throw InvalidTradeIn::because(\sprintf('%s is 1 to 64 visible ASCII characters.', $what));
        }

        return $value;
    }

    public static function quantity(int $quantity, int $minimum, string $what): int
    {
        if ($quantity < $minimum || $quantity > Item::MAX_QUANTITY) {
            throw InvalidTradeIn::because(\sprintf('%s is %d to %d.', $what, $minimum, Item::MAX_QUANTITY));
        }

        return $quantity;
    }
}
