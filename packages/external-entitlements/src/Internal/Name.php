<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Internal;

use Phil\ExternalEntitlements\Exception\InvalidEntitlement;

/**
 * The shapes of the names the library stores, checked once where they come in.
 *
 * @internal
 */
final class Name
{
    /** 191 characters fit a utf8mb4 index of MySQL, where an application keeps them. */
    public const int ID = 191;

    public const int KEY = 64;

    /**
     * A source or a feature: lowercase, so that `patreon` and `Patreon` are one key, and starting with a letter, so
     * that PHP never turns it into an integer array key.
     */
    public static function key(string $key, string $name): string
    {
        if (1 !== preg_match('/^[a-z][a-z0-9._:-]{0,63}$/D', $key)) {
            throw InvalidEntitlement::because(\sprintf('the %s is not a key of lowercase letters, digits, dots, colons, dashes and underscores starting with a letter, %d at most', $name, self::KEY));
        }

        return $key;
    }

    /**
     * A member or a level as the platform names it: Patreon gives UUIDs to members and numbers to tiers, GitHub
     * base64 node ids to sponsor tiers, whose padding is `=`.
     */
    public static function id(string $id, string $name): string
    {
        if (1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9._:@=-]{0,190}$/D', $id)) {
            throw InvalidEntitlement::because(\sprintf('the %s is not an id of letters, digits, dots, colons, at signs, equals signs, dashes and underscores, %d at most', $name, self::ID));
        }

        return $id;
    }
}
