<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Domain\ValueObject;

use Phil\Ddd\Exception\InvalidValue;

/**
 * Who acts at a register, as the application names them.
 *
 * @internal
 */
final readonly class RegisterPerson
{
    public static function checked(string $by): string
    {
        if ('' === trim($by) || mb_strlen($by) > 255) {
            throw InvalidValue::because('A person at the register is named in 1 to 255 characters.');
        }

        return $by;
    }
}
