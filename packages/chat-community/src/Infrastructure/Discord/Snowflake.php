<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Infrastructure\Discord;

use InvalidArgumentException;

/**
 * A Discord id: a 64-bit integer written in decimal. Checked before it goes into a path of the API.
 */
final class Snowflake
{
    public static function isValid(string $id): bool
    {
        return 1 === preg_match('/^\d{1,20}$/D', $id);
    }

    /**
     * Decimal digits alone cannot point a request of the API at another host or path.
     *
     * @psalm-taint-escape ssrf
     */
    public static function assert(string $id, string $what): string
    {
        if (!self::isValid($id)) {
            throw new InvalidArgumentException(\sprintf('The %s id "%s" is not a Discord id.', $what, $id));
        }

        return $id;
    }
}
