<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Domain\LinkedRoles;

use DateTimeImmutable;

/**
 * How the server compares a member's value with the threshold its administrators set on a linked role. The cases
 * carry Discord's numbers, which its API names in the same order.
 */
enum MetadataType: int
{
    case IntegerLessThanOrEqual = 1;
    case IntegerGreaterThanOrEqual = 2;
    case IntegerEqual = 3;
    case IntegerNotEqual = 4;
    /** The member's date is at least the threshold's number of days ago: "member for N days". */
    case DatetimeLessThanOrEqual = 5;
    case DatetimeGreaterThanOrEqual = 6;
    case BooleanEqual = 7;
    case BooleanNotEqual = 8;

    public function accepts(bool|int|DateTimeImmutable $value): bool
    {
        return match ($this) {
            self::IntegerLessThanOrEqual, self::IntegerGreaterThanOrEqual, self::IntegerEqual, self::IntegerNotEqual => \is_int($value),
            self::DatetimeLessThanOrEqual, self::DatetimeGreaterThanOrEqual => $value instanceof DateTimeImmutable,
            self::BooleanEqual, self::BooleanNotEqual => \is_bool($value),
        };
    }
}
