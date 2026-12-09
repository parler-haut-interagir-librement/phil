<?php

declare(strict_types=1);

namespace Phil\ContentTransfer;

use Phil\ContentTransfer\Exception\InvalidTransfer;

/**
 * The values the library takes from the application, checked once at its door.
 *
 * A kind — `page`, `media`, `author`, `term` — is 1 to 32 lowercase ASCII letters, digits, `_` or `-`, starting with a
 * letter. The identifier of an item, on the source site or on the target site, is 1 to 191 bytes of printable UTF-8.
 * The identifier of a site is 1 to 100 lowercase ASCII letters, digits, `.` or `-`, starting and ending with a letter
 * or a digit. A field's name is 1 to 100 ASCII letters, digits, `_`, `.` or `-`, starting with a letter or `_`.
 */
final class Identifier
{
    public const int MAX_ID_LENGTH = 191;

    private function __construct()
    {
    }

    public static function kind(string $kind): string
    {
        if (1 !== preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $kind)) {
            throw InvalidTransfer::because('A kind is 1 to 32 lowercase letters, digits, "_" or "-", starting with a letter.');
        }

        return $kind;
    }

    public static function id(string $id): string
    {
        if ('' === trim($id) || \strlen($id) > self::MAX_ID_LENGTH || 1 !== preg_match('/^\P{C}+$/Du', $id)) {
            throw InvalidTransfer::because(\sprintf('The identifier of an item is 1 to %d bytes of printable UTF-8.', self::MAX_ID_LENGTH));
        }

        return $id;
    }

    public static function site(string $site): string
    {
        if (1 !== preg_match('/^[a-z0-9](?:[a-z0-9.-]{0,98}[a-z0-9])?$/D', $site)) {
            throw InvalidTransfer::because('The identifier of a site is 1 to 100 lowercase letters, digits, "." or "-", starting and ending with a letter or a digit.');
        }

        return $site;
    }

    public static function field(string $field): string
    {
        if (1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_.-]{0,99}$/D', $field)) {
            throw InvalidTransfer::because('The name of a field is 1 to 100 letters, digits, "_", "." or "-", starting with a letter or "_".');
        }

        return $field;
    }
}
