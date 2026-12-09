<?php

declare(strict_types=1);

namespace Phil\VerificationMarks;

use Phil\VerificationMarks\Exception\InvalidMark;

/**
 * The identifiers the library takes from the application, checked once at its door.
 *
 * A member, and the identifier of a subject, is a stable identifier of the application, 1 to 191 bytes of printable
 * UTF-8, never an email address. A mark is a ULID in its canonical form, 26 characters of Crockford's base 32, as the
 * library gives it.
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
            throw InvalidMark::because(\sprintf('A member or a subject is a stable identifier of 1 to %d bytes of printable UTF-8, never an email address.', self::MAX_MEMBER_LENGTH));
        }

        return $member;
    }

    public static function mark(string $mark): string
    {
        if (1 !== preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $mark)) {
            throw InvalidMark::because('A mark is a ULID of 26 characters in uppercase base 32, as the library gives it.');
        }

        return $mark;
    }
}
