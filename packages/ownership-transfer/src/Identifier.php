<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer;

use Phil\OwnershipTransfer\Exception\InvalidTransfer;

/**
 * The values the library takes from the application, checked once at its door.
 *
 * A member, and the identifier of a resource, is a stable identifier of the application, 1 to 191 bytes of printable
 * UTF-8, never an email address. A name — the type of a resource, the role a former owner keeps — is 1 to 32 lowercase
 * ASCII letters, digits, `_` or `-`, starting with a letter. A transfer is a ULID in its canonical form, as the library
 * gives it. The reason of a forced transfer is 1 to 500 characters of UTF-8, without control characters other than line
 * breaks and tabs.
 */
final class Identifier
{
    public const int MAX_MEMBER_LENGTH = 191;

    public const int MAX_REASON_LENGTH = 500;

    private function __construct()
    {
    }

    public static function member(string $member): string
    {
        if ('' === trim($member) || \strlen($member) > self::MAX_MEMBER_LENGTH || !mb_check_encoding($member, 'UTF-8') || 1 === preg_match('/[\p{C}@]/u', $member)) {
            throw InvalidTransfer::because(\sprintf('A member or a resource is a stable identifier of 1 to %d bytes of printable UTF-8, never an email address.', self::MAX_MEMBER_LENGTH));
        }

        return $member;
    }

    /**
     * @param string $what what the name is, for the message: "The type of a resource", "A role"
     */
    public static function name(string $name, string $what): string
    {
        if (1 !== preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $name)) {
            throw InvalidTransfer::because($what.' is 1 to 32 lowercase letters, digits, "_" or "-", starting with a letter.');
        }

        return $name;
    }

    public static function transfer(string $transfer): string
    {
        if (1 !== preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $transfer)) {
            throw InvalidTransfer::because('A transfer is a ULID of 26 characters in uppercase base 32, as the library gives it.');
        }

        return $transfer;
    }

    /**
     * The reason, its surrounding blanks trimmed and its line breaks as `\n`: a browser sends those of a form as CRLF.
     */
    public static function reason(string $reason): string
    {
        $reason = trim(str_replace(["\r\n", "\r"], "\n", $reason));

        if ('' === $reason || !mb_check_encoding($reason, 'UTF-8') || mb_strlen($reason) > self::MAX_REASON_LENGTH || 1 === preg_match('/[^\P{C}\n\t]/u', $reason)) {
            throw InvalidTransfer::because(\sprintf('A reason is 1 to %d characters of text, without control characters other than line breaks and tabs.', self::MAX_REASON_LENGTH));
        }

        return $reason;
    }
}
