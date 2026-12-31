<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\Stockroom\Exception\InvalidStock;
use Phil\Stockroom\Identifier;
use Phil\Stockroom\Quantity;
use Phil\Stockroom\Text;

/**
 * The identifiers, texts and quantities the library keeps have the shapes and bounds of `phil/stockroom`, since they
 * go into its journal; a value refused throws this library's own exception.
 *
 * @internal
 */
final class Field
{
    private function __construct()
    {
    }

    /**
     * @throws InvalidRental when the value does not have the shape of an identifier
     */
    public static function identifier(string $value, string $what): string
    {
        try {
            return Identifier::check($value, $what);
        } catch (InvalidStock $invalidStock) {
            throw new InvalidRental($invalidStock->getMessage(), previous: $invalidStock);
        }
    }

    /**
     * @throws InvalidRental when the value is empty, too long or holds a control character
     */
    public static function text(string $value, string $what, int $max = Text::NAME): string
    {
        try {
            return Text::check($value, $what, $max);
        } catch (InvalidStock $invalidStock) {
            throw new InvalidRental($invalidStock->getMessage(), previous: $invalidStock);
        }
    }

    /**
     * @throws InvalidRental when the quantity is below one or above the bound of the stockroom
     */
    public static function quantity(int $quantity): int
    {
        try {
            return Quantity::check($quantity);
        } catch (InvalidStock $invalidStock) {
            throw new InvalidRental($invalidStock->getMessage(), previous: $invalidStock);
        }
    }
}
