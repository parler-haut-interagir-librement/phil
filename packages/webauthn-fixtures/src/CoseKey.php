<?php

declare(strict_types=1);

namespace Phil\WebauthnFixtures;

/**
 * Public keys written as COSE keys (RFC 9053), as an authenticator puts them in its attested credential data.
 *
 * @internal
 */
final class CoseKey
{
    private function __construct()
    {
    }

    /**
     * A P-256 key for ES256. OpenSSL drops the leading zero bytes of a coordinate, about once in 256 keys; COSE wants 32
     * bytes each.
     */
    public static function ec2(string $x, string $y): string
    {
        return CborWriter::map([1 => 2, 3 => -7, -1 => 1, -2 => CborWriter::bytes(str_pad($x, 32, "\0", \STR_PAD_LEFT)), -3 => CborWriter::bytes(str_pad($y, 32, "\0", \STR_PAD_LEFT))]);
    }

    /**
     * An Ed25519 key for EdDSA.
     */
    public static function okp(string $publicKey): string
    {
        return CborWriter::map([1 => 1, 3 => -8, -1 => 6, -2 => CborWriter::bytes($publicKey)]);
    }

    /**
     * An RSA key for RS256.
     */
    public static function rsa(string $modulus, string $exponent): string
    {
        return CborWriter::map([1 => 3, 3 => -257, -1 => CborWriter::bytes($modulus), -2 => CborWriter::bytes($exponent)]);
    }
}
