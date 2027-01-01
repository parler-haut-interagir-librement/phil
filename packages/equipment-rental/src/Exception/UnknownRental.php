<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Exception;

use OutOfBoundsException;

/**
 * A rental, an equipment, a kit or an item that the stores do not hold. The message never repeats the identifier asked
 * for, which may come from an address and reach a log.
 */
final class UnknownRental extends OutOfBoundsException implements RentalException
{
    public static function rental(): self
    {
        return new self('There is no rental with this identifier.');
    }

    public static function equipment(): self
    {
        return new self('There is no equipment with this identifier.');
    }

    public static function kit(): self
    {
        return new self('There is no kit with this identifier.');
    }

    public static function item(): self
    {
        return new self('The stockroom has no item with this identifier.');
    }
}
