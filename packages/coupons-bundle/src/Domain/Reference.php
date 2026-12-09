<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Domain;

use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;

/**
 * The application's reference of an item, as items, scopes and unlocked items name it: `donation`,
 * `ticket:early-bird`, `membership:family`.
 */
final class Reference
{
    private function __construct()
    {
    }

    /**
     * Returns the reference, or refuses it: up to 128 lowercase letters, digits, `_`, `.`, `:` or `-`, starting with a
     * letter or a digit.
     */
    public static function check(string $reference): string
    {
        if (1 !== preg_match('/^[a-z0-9][a-z0-9_.:-]{0,127}$/D', $reference)) {
            throw InvalidCoupon::because(\sprintf('"%s" is not an item reference: up to 128 lowercase letters, digits, "_", ".", ":" or "-".', mb_scrub(mb_substr($reference, 0, 160))));
        }

        return $reference;
    }

    /**
     * Checks each reference, and keeps each once.
     *
     * @param list<string> $references
     *
     * @return list<string>
     */
    public static function list(array $references): array
    {
        return array_values(array_unique(array_map(self::check(...), $references)));
    }
}
