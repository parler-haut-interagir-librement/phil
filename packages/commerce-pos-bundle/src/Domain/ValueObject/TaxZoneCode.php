<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Domain\ValueObject;

use Phil\Ddd\Exception\InvalidValue;

/**
 * The tax zone a register or a session names, as the application's tax rates know it: `QC`.
 */
final readonly class TaxZoneCode
{
    /** The width of the core's own `tax_zone` columns, which the order copies it to. */
    private const int MAX_LENGTH = 64;

    public static function checked(?string $zone): ?string
    {
        if (null !== $zone && ('' === trim($zone) || mb_strlen($zone) > self::MAX_LENGTH)) {
            throw InvalidValue::because(\sprintf('A tax zone, when given, has a name of 1 to %d characters.', self::MAX_LENGTH));
        }

        return $zone;
    }
}
