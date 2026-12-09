<?php

declare(strict_types=1);

namespace Phil\CuratedLists;

use Phil\CuratedLists\Exception\InvalidCuratedList;

/**
 * The identifiers the library takes from the application, checked once at its door.
 *
 * A member is a stable identifier of the application, 1 to 191 bytes of printable UTF-8, never an email address. A list
 * and an entry are ULIDs in their canonical form, 26 characters of Crockford's base 32, as the library gives them.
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
            throw InvalidCuratedList::because(\sprintf('A member is a stable identifier of 1 to %d bytes of printable UTF-8, never an email address.', self::MAX_MEMBER_LENGTH));
        }

        return $member;
    }

    public static function list(string $list): string
    {
        return self::ulid($list, 'A list');
    }

    public static function entry(string $entry): string
    {
        return self::ulid($entry, 'An entry');
    }

    private static function ulid(string $id, string $name): string
    {
        if (1 !== preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $id)) {
            throw InvalidCuratedList::because(\sprintf('%s is a ULID of 26 characters in uppercase base 32, as the library gives it.', $name));
        }

        return $id;
    }
}
