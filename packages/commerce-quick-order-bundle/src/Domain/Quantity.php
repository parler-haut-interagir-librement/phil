<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Domain;

/**
 * The units one line holds, in a paste, a shopping list or the cart once applied.
 */
final class Quantity
{
    /** The bound of the core's wish lists, so that a list copies into either. */
    public const int MAX = 9_999;

    private function __construct()
    {
    }

    public static function isValid(int $quantity): bool
    {
        return $quantity >= 1 && $quantity <= self::MAX;
    }
}
