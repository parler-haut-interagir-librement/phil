<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads;

use Phil\DigitalDownloads\Exception\InvalidDownload;

/**
 * The address a purchase is delivered to, as the package keeps it: trimmed and in lowercase, so that the same buyer
 * finds every purchase on one page whatever case the shop received. It is checked only for its shape; whether it
 * receives mail is the application's concern.
 */
final class Email
{
    private function __construct()
    {
    }

    public static function normalize(string $email): string
    {
        $valid = mb_check_encoding($email, 'UTF-8');
        $email = mb_strtolower(trim($email));
        $at = strrpos($email, '@');

        if (!$valid || false === $at || 0 === $at || $at === \strlen($email) - 1 || \strlen($email) > 254 || 1 === preg_match('/[\s\p{C}]/u', $email)) {
            throw InvalidDownload::because('A purchase is delivered to an address of the form name@domain, of 254 bytes at most.');
        }

        return $email;
    }
}
