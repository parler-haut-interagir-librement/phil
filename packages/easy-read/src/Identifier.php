<?php

declare(strict_types=1);

namespace Phil\EasyRead;

use Phil\EasyRead\Exception\InvalidVersion;

/**
 * The identifiers the library takes from the application, checked once at its door.
 *
 * A member, and the identifier of a content item, is a stable identifier of the application, 1 to 191 bytes of
 * printable UTF-8, never an email address. A version is a ULID in its canonical form, 26 characters of Crockford's
 * base 32, as the library gives it. A locale is a BCP 47 tag such as `fr`, `fr-CA` or `en`. A source fingerprint is
 * what the application gives to tell one state of the source from another, 1 to 128 ASCII letters, digits, `.`, `_`,
 * `:` or `-`, such as a revision number or the hash fingerprint() gives.
 */
final class Identifier
{
    public const int MAX_MEMBER_LENGTH = 191;

    private function __construct()
    {
    }

    public static function member(string $member): string
    {
        if ('' === trim($member) || \strlen($member) > self::MAX_MEMBER_LENGTH || !mb_check_encoding($member, 'UTF-8') || 1 === preg_match('/[\p{C}@]/u', $member)) {
            throw InvalidVersion::because(\sprintf('A member or a content identifier is a stable identifier of 1 to %d bytes of printable UTF-8, never an email address.', self::MAX_MEMBER_LENGTH));
        }

        return $member;
    }

    public static function version(string $version): string
    {
        if (1 !== preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $version)) {
            throw InvalidVersion::because('A version is a ULID of 26 characters in uppercase base 32, as the library gives it.');
        }

        return $version;
    }

    public static function locale(string $locale): string
    {
        if (1 !== preg_match('/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8}){0,3}$/D', $locale)) {
            throw InvalidVersion::because('A locale is a BCP 47 tag, such as "fr", "fr-CA" or "en".');
        }

        return $locale;
    }

    /**
     * The language of a locale, in lowercase: `fr` for `fr-CA`.
     */
    public static function language(string $locale): string
    {
        return explode('-', self::locale($locale))[0];
    }

    public static function fingerprint(string $fingerprint): string
    {
        if (1 !== preg_match('/^[A-Za-z0-9._:-]{1,128}$/D', $fingerprint)) {
            throw InvalidVersion::because('A source fingerprint is 1 to 128 ASCII letters, digits, ".", "_", ":" or "-".');
        }

        return $fingerprint;
    }
}
