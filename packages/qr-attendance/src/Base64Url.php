<?php

declare(strict_types=1);

namespace Phil\QrAttendance;

use SensitiveParameter;
use SodiumException;

/**
 * URL-safe base64 without padding, the alphabet of every part of a code: it travels in a QR code, in a link and in a
 * form field unchanged. Read in constant time by libsodium, so a key read from the environment leaks nothing through
 * the time it takes.
 *
 * @internal
 */
final readonly class Base64Url
{
    public static function encode(#[SensitiveParameter] string $bytes): string
    {
        return sodium_bin2base64($bytes, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    /**
     * The bytes written, or null when the text is not URL-safe base64 without padding.
     */
    public static function decode(#[SensitiveParameter] string $text): ?string
    {
        try {
            return sodium_base642bin($text, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        } catch (SodiumException) {
            return null;
        }
    }
}
