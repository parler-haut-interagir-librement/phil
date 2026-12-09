<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp;

use OpenSSLAsymmetricKey;
use Phil\WebauthnStepUp\Exception\MalformedInput;
use Phil\WebauthnStepUp\Internal\Cbor;
use Phil\WebauthnStepUp\Internal\Der;

/**
 * The public key of a passkey: a P-256 key used with ES256, an RSA key of at least 2048 bits used with RS256, or an
 * Ed25519 key used with EdDSA. It is read from the form the application stored at registration — the COSE key of the
 * attested credential data, as most WebAuthn libraries keep it, or the SubjectPublicKeyInfo that the browser's
 * `getPublicKey()` gives — and verifies the signatures of assertions, ECDSA ones in DER as WebAuthn writes them.
 */
final readonly class PublicKey
{
    public const int MIN_RSA_BITS = 2048;

    /** The longest stored key read: an RSA key of 8192 bits fits with room to spare. */
    public const int MAX_LENGTH = 2048;

    private const string ED25519_SPKI_PREFIX = "\x30\x2a\x30\x05\x06\x03\x2b\x65\x70\x03\x21\x00";

    private const string P256_SPKI_PREFIX = "\x30\x59\x30\x13\x06\x07\x2a\x86\x48\xce\x3d\x02\x01\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07\x03\x42\x00\x04";

    private const string RSA_ALGORITHM = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";

    /**
     * @param non-empty-string $material the PEM of a P-256 or RSA key, the 32 bytes of an Ed25519 key
     */
    private function __construct(
        public Algorithm $algorithm,
        private string $material,
    ) {
    }

    /**
     * Reads a COSE key (RFC 9052, RFC 9053): an EC2 key on P-256 with ES256, an RSA key with RS256, an OKP key on
     * Ed25519 with EdDSA.
     *
     * @throws MalformedInput when the bytes are not such a key
     */
    public static function fromCose(string $cose): self
    {
        if (\strlen($cose) > self::MAX_LENGTH) {
            throw MalformedInput::because('The COSE key is too long.');
        }

        $map = Cbor::decode($cose);

        if (!\is_array($map)) {
            throw MalformedInput::because('A COSE key is a map.');
        }

        $alg = $map[3] ?? null;

        return match ([$map[1] ?? null, \is_int($alg) ? Algorithm::tryFrom($alg) : null]) {
            [2, Algorithm::ES256] => 1 === ($map[-1] ?? null)
                ? self::p256(self::member($map, -2), self::member($map, -3))
                : throw MalformedInput::because('An EC2 key is on P-256.'),
            [3, Algorithm::RS256] => self::rsa(self::member($map, -1), self::member($map, -2)),
            [1, Algorithm::EdDSA] => 6 === ($map[-1] ?? null)
                ? self::ed25519(self::member($map, -2))
                : throw MalformedInput::because('An OKP key is on Ed25519.'),
            default => throw MalformedInput::because('A passkey is an ES256, RS256 or EdDSA key.'),
        };
    }

    /**
     * Reads a SubjectPublicKeyInfo in DER, as `AuthenticatorAttestationResponse.getPublicKey()` gives it: an Ed25519
     * key is used with EdDSA, a P-256 key with ES256, an RSA key with RS256.
     *
     * @throws MalformedInput when the bytes are not such a key
     */
    public static function fromSpki(string $der): self
    {
        if (\strlen($der) > self::MAX_LENGTH) {
            throw MalformedInput::because('The public key is too long.');
        }

        if (44 === \strlen($der) && str_starts_with($der, self::ED25519_SPKI_PREFIX)) {
            return self::ed25519(substr($der, 12));
        }

        if (91 === \strlen($der) && str_starts_with($der, self::P256_SPKI_PREFIX)) {
            return self::p256(substr($der, 27, 32), substr($der, 59));
        }

        $key = self::load(Der::pem($der));
        $details = openssl_pkey_get_details($key);

        if (false === $details || \OPENSSL_KEYTYPE_RSA !== $details['type']) {
            throw MalformedInput::because('A passkey is an Ed25519, P-256 or RSA key.');
        }

        /** @var array{n: string, e: string} $rsa */
        $rsa = $details['rsa'];

        return self::rsa($rsa['n'], $rsa['e']);
    }

    /**
     * Whether the signature over the input holds.
     */
    public function verify(string $input, string $signature): bool
    {
        if (Algorithm::EdDSA === $this->algorithm) {
            return \SODIUM_CRYPTO_SIGN_BYTES === \strlen($signature) && sodium_crypto_sign_verify_detached($signature, $input, $this->material);
        }

        return 1 === openssl_verify($input, $signature, $this->material, \OPENSSL_ALGO_SHA256);
    }

    private static function p256(string $x, string $y): self
    {
        if (32 !== \strlen($x) || 32 !== \strlen($y)) {
            throw MalformedInput::because('A P-256 point has two coordinates of 32 bytes.');
        }

        $pem = Der::pem(self::P256_SPKI_PREFIX.$x.$y);
        self::load($pem);

        return new self(Algorithm::ES256, $pem);
    }

    private static function rsa(string $modulus, string $exponent): self
    {
        $modulus = ltrim($modulus, "\x00");
        $exponent = ltrim($exponent, "\x00");

        if (8 * \strlen($modulus) < self::MIN_RSA_BITS || '' === $exponent || \strlen($exponent) > 8) {
            throw MalformedInput::because(\sprintf('An RSA key has a modulus of at least %d bits and an exponent of at most 64.', self::MIN_RSA_BITS));
        }

        $key = Der::encode(0x30, Der::unsigned($modulus).Der::unsigned($exponent));

        return new self(Algorithm::RS256, Der::pem(Der::encode(0x30, self::RSA_ALGORITHM.Der::encode(0x03, "\x00".$key))));
    }

    private static function ed25519(string $x): self
    {
        if (\SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES !== \strlen($x)) {
            throw MalformedInput::because('An Ed25519 key holds 32 bytes.');
        }

        return new self(Algorithm::EdDSA, $x);
    }

    /**
     * @param array<array-key, mixed> $map
     */
    private static function member(array $map, int $label): string
    {
        $value = $map[$label] ?? null;

        return \is_string($value) && '' !== $value ? $value : throw MalformedInput::because(\sprintf('The COSE key has no member %d.', $label));
    }

    private static function load(string $pem): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_get_public($pem);

        return false !== $key ? $key : throw MalformedInput::because('OpenSSL does not read the public key.');
    }
}
