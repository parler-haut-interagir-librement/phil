<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads;

use Phil\DigitalDownloads\Exception\InvalidDownload;

/**
 * The address a purchase is delivered to, as the package keeps it: trimmed, its domain in lowercase, its local part as
 * the shop received it. The local part may tell two mailboxes apart by case alone (RFC 5321, section 2.4), and the
 * download page of one address must not list the purchases of another. It is checked only for its shape; whether it
 * receives mail is the application's concern.
 */
final class Email
{
    private function __construct()
    {
    }

    public static function normalize(string $email): string
    {
        $email = trim($email);
        $at = strrpos($email, '@');

        if (false === $at || !mb_check_encoding($email, 'UTF-8')) {
            throw self::malformed();
        }

        $email = substr($email, 0, $at).'@'.mb_strtolower(substr($email, $at + 1));

        if (0 === $at || $at === \strlen($email) - 1 || \strlen($email) > 254 || 1 === preg_match('/[\s\p{C}]/u', $email)) {
            throw self::malformed();
        }

        return $email;
    }

    private static function malformed(): InvalidDownload
    {
        return InvalidDownload::because('A purchase is delivered to an address of the form name@domain, of 254 bytes at most.');
    }
}
