<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Internal;

use Phil\WebauthnStepUp\Exception\MalformedInput;
use SodiumException;

/**
 * Base64url without padding (RFC 4648 §5), as WebAuthn writes it, read strictly: an alphabet of 64 characters, no
 * padding, no white space, and a last character whose unused bits are zero, so that each value has one spelling.
 *
 * @internal
 */
final class Base64Url
{
    private function __construct()
    {
    }

    public static function encode(string $bytes): string
    {
        return sodium_bin2base64($bytes, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    /**
     * @throws MalformedInput when the text is not canonical unpadded base64url
     */
    public static function decode(string $text): string
    {
        try {
            return sodium_base642bin($text, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING, '');
        } catch (SodiumException) {
            throw MalformedInput::because('The value is not canonical unpadded base64url.');
        }
    }
}
