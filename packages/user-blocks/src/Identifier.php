<?php

declare(strict_types=1);

namespace Phil\UserBlocks;

use Phil\UserBlocks\Exception\InvalidUserBlock;

/**
 * The identifiers the library takes from the application, checked once at its door.
 *
 * A member is a stable identifier of the application, 1 to 191 bytes of printable UTF-8, never an email address. A group
 * names a place where content is posted — a group, a forum section, a space, a channel —: 1 to 191 letters, digits, `.`,
 * `_`, `:`, `/` or `-`, starting with a letter or a digit. A domain is a host in its ASCII form, as `phil/url` gives it:
 * 1 to 253 characters, labels of 1 to 63 letters, digits or `-`, never starting or ending with `-`; it is read in
 * lowercase, without a trailing dot.
 */
final class Identifier
{
    public const int MAX_MEMBER_LENGTH = 191;

    public const int MAX_GROUP_LENGTH = 191;

    public const int MAX_DOMAIN_LENGTH = 253;

    private const string LABEL = '(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)';

    private function __construct()
    {
    }

    public static function member(string $member): string
    {
        if ('' === trim($member) || \strlen($member) > self::MAX_MEMBER_LENGTH || !mb_check_encoding($member, 'UTF-8') || 1 === preg_match('/[\p{C}@]/u', $member)) {
            throw InvalidUserBlock::because(\sprintf('A member is a stable identifier of 1 to %d bytes of printable UTF-8, never an email address.', self::MAX_MEMBER_LENGTH));
        }

        return $member;
    }

    public static function group(string $group): string
    {
        if (1 !== preg_match('#^[A-Za-z0-9][A-Za-z0-9._:/-]{0,190}$#D', $group)) {
            throw InvalidUserBlock::because(\sprintf('A group is 1 to %d letters, digits, ".", "_", ":", "/" or "-", starting with a letter or a digit.', self::MAX_GROUP_LENGTH));
        }

        return $group;
    }

    public static function domain(string $domain): string
    {
        $host = strtolower(str_ends_with($domain, '.') ? substr($domain, 0, -1) : $domain);

        if (\strlen($host) > self::MAX_DOMAIN_LENGTH || 1 !== preg_match('/^'.self::LABEL.'(?:\.'.self::LABEL.')*$/D', $host)) {
            throw InvalidUserBlock::because(\sprintf('A domain is a host in its ASCII form, 1 to %d characters: labels of letters, digits or "-", as phil/url gives it, never an address.', self::MAX_DOMAIN_LENGTH));
        }

        return $host;
    }
}
