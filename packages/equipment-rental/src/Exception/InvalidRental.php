<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Exception;

use InvalidArgumentException;

/**
 * A value the library does not take, or a rental asked to do what its state does not allow: handing over a rental that
 * was cancelled, taking back more pieces than are out.
 */
final class InvalidRental extends InvalidArgumentException implements RentalException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
