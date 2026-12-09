<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Internal;

/**
 * The few DER (X.690) encodings a public key needs to reach OpenSSL: a tag and its content with the shortest length,
 * an unsigned integer, and the PEM armour around a SubjectPublicKeyInfo.
 *
 * @internal
 */
final class Der
{
    private function __construct()
    {
    }

    /**
     * @param int<0, 255> $tag
     */
    public static function encode(int $tag, string $content): string
    {
        $length = \strlen($content);

        if ($length < 0x80) {
            return pack('CC', $tag, $length).$content;
        }

        $bytes = ltrim(pack('N', $length), "\x00");

        return pack('CC', $tag, 0x80 | \strlen($bytes)).$bytes.$content;
    }

    /**
     * An INTEGER of a non-empty unsigned big-endian value, a zero byte before a first byte whose high bit is set.
     */
    public static function unsigned(string $value): string
    {
        return self::encode(0x02, \ord($value[0]) >= 0x80 ? "\x00".$value : $value);
    }

    /**
     * @return non-empty-string
     */
    public static function pem(string $der): string
    {
        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(sodium_bin2base64($der, \SODIUM_BASE64_VARIANT_ORIGINAL), 64, "\n")."-----END PUBLIC KEY-----\n";
    }
}
