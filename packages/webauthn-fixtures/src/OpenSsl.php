<?php

declare(strict_types=1);

namespace Phil\WebauthnFixtures;

use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * The calls the authenticators make to OpenSSL, each failure thrown. No test can make OpenSSL fail, so the checks are
 * kept here, apart from what the authenticators decide.
 *
 * @internal
 */
final class OpenSsl
{
    private function __construct()
    {
    }

    /**
     * @param array<string, int|string> $options those of `openssl_pkey_new()`
     *
     * @return array{non-empty-string, OpenSSLAsymmetricKey} the private key in PEM, and the key
     */
    public static function make(array $options): array
    {
        $key = openssl_pkey_new($options);

        if (!$key instanceof OpenSSLAsymmetricKey || !openssl_pkey_export($key, $private) || !\is_string($private) || '' === $private) {
            throw new RuntimeException('OpenSSL could not make a key.');
        }

        return [$private, $key];
    }

    public static function publicKey(string $pem): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_get_public($pem);

        if (!$key instanceof OpenSSLAsymmetricKey) {
            throw new RuntimeException('OpenSSL could not read the public key.');
        }

        return $key;
    }

    /**
     * The public key in PEM.
     */
    public static function publicPem(OpenSSLAsymmetricKey $key): string
    {
        $details = openssl_pkey_get_details($key);

        if (!\is_array($details) || !\is_string($details['key'])) {
            throw new RuntimeException('OpenSSL could not read the key.');
        }

        return $details['key'];
    }

    /**
     * The coordinates of an elliptic-curve key, as OpenSSL gives them: without their leading zero bytes.
     *
     * @return array{string, string}
     */
    public static function point(OpenSSLAsymmetricKey $key): array
    {
        $details = openssl_pkey_get_details($key);

        if (!\is_array($details) || !\is_array($details['ec']) || !\is_string($details['ec']['x']) || !\is_string($details['ec']['y'])) {
            throw new RuntimeException('OpenSSL could not read the point.');
        }

        return [$details['ec']['x'], $details['ec']['y']];
    }

    /**
     * The modulus and exponent of an RSA key.
     *
     * @return array{string, string}
     */
    public static function rsa(OpenSSLAsymmetricKey $key): array
    {
        $details = openssl_pkey_get_details($key);

        if (!\is_array($details) || !\is_array($details['rsa']) || !\is_string($details['rsa']['n']) || !\is_string($details['rsa']['e'])) {
            throw new RuntimeException('OpenSSL could not read the modulus.');
        }

        return [$details['rsa']['n'], $details['rsa']['e']];
    }

    /**
     * A SHA-256 signature, DER-encoded for ECDSA as WebAuthn writes it.
     */
    public static function sign(string $input, OpenSSLAsymmetricKey|string $key): string
    {
        if (!openssl_sign($input, $signature, $key, \OPENSSL_ALGO_SHA256) || !\is_string($signature)) {
            throw new RuntimeException('OpenSSL could not sign.');
        }

        return $signature;
    }
}
