<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain;

use Phil\LodgingBundle\Domain\Exception\InvalidLodging;

/**
 * The rule every identifier of the bundle follows — event, guest, room, bed, block: a letter or a digit, then up to 63
 * letters, digits, `.`, `_` or `-`. A guest is named by the application's opaque identifier, never by a name or an
 * e-mail address, which the bundle has no use for.
 */
final class Identifier
{
    public const int MAX_LENGTH = 64;

    private const string PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/D';

    private function __construct()
    {
    }

    /**
     * @return non-empty-string
     *
     * @throws InvalidLodging
     */
    public static function check(string $value, string $what): string
    {
        if (1 !== preg_match(self::PATTERN, $value)) {
            throw InvalidLodging::because(\sprintf('The %s identifier is a letter or a digit, then up to 63 letters, digits, ".", "_" or "-".', $what));
        }

        return $value;
    }
}
