<?php

declare(strict_types=1);

namespace Phil\CommerceConsignmentBundle\Domain\Service;

use Phil\Ddd\Exception\InvalidValue;

/**
 * The checks of what the ledger stores: an identifier fits its 64-character column, a quantity is a unit or more.
 */
final class LedgerInput
{
    /**
     * Checks an identifier the ledger stores in a 64-character column: a SKU, a location, a consignor, a reference.
     *
     * @throws InvalidValue
     */
    public static function identifier(string $value, string $what): string
    {
        if ('' === trim($value) || mb_strlen($value) > 64 || 1 === preg_match('/[\x00-\x1F\x7F]/', $value)) {
            throw InvalidValue::because(\sprintf('A %s has 1 to 64 characters, none of them a control character; "%s" does not.', $what, mb_substr($value, 0, 80)));
        }

        return $value;
    }

    /**
     * @throws InvalidValue
     */
    public static function quantity(int $quantity, string $what = 'quantity'): int
    {
        if ($quantity < 1) {
            throw InvalidValue::because(\sprintf('A %s is one unit or more; %d is not.', $what, $quantity));
        }

        return $quantity;
    }
}
