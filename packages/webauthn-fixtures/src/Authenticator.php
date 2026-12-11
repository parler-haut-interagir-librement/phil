<?php

declare(strict_types=1);

namespace Phil\WebauthnFixtures;

use BackedEnum;
use InvalidArgumentException;
use OpenSSLAsymmetricKey;
use RuntimeException;
use SodiumException;

/**
 * An authenticator that holds a key of one algorithm — ES256, RS256 or EdDSA —, writes its public key as COSE and as
 * SPKI, and answers a sign-in as a browser serializes it, with any part of the answer replaced or tampered with. The
 * keys are made once per algorithm and process: RSA keys are slow to generate.
 */
final class Authenticator
{
    /** COSE algorithm identifiers (IANA COSE Algorithms registry). */
    public const int ES256 = -7;

    public const int RS256 = -257;

    public const int EdDSA = -8;

    public readonly int $algorithm;

    /** @var array<int, array{string, string}> the private and public halves, by algorithm */
    private static array $keys = [];

    /**
     * @param int|BackedEnum $algorithm a COSE identifier, or an enum backed by one
     */
    public function __construct(int|BackedEnum $algorithm = self::ES256)
    {
        $identifier = $algorithm instanceof BackedEnum ? $algorithm->value : $algorithm;

        $this->algorithm = \in_array($identifier, [self::ES256, self::RS256, self::EdDSA], true)
            ? $identifier
            : throw new InvalidArgumentException('ES256 (-7), RS256 (-257) or EdDSA (-8).');
    }

    public function cose(): string
    {
        [, $public] = $this->keys();

        return match ($this->algorithm) {
            self::EdDSA => CborWriter::map([1 => 1, 3 => -8, -1 => 6, -2 => CborWriter::bytes($public)]),
            self::ES256 => CborWriter::map([1 => 2, 3 => -7, -1 => 1, -2 => CborWriter::bytes($this->ec()['x']), -3 => CborWriter::bytes($this->ec()['y'])]),
            default => CborWriter::map([1 => 3, 3 => -257, -1 => CborWriter::bytes($this->rsa()['n']), -2 => CborWriter::bytes($this->rsa()['e'])]),
        };
    }

    public function spki(): string
    {
        [, $public] = $this->keys();

        // RFC 8410: the SubjectPublicKeyInfo of Ed25519 is a fixed prefix and the 32 bytes of the key.
        return self::EdDSA === $this->algorithm ? "\x30\x2a\x30\x05\x06\x03\x2b\x65\x70\x03\x21\x00".$public : self::der($public);
    }

    public function sign(string $input): string
    {
        [$private] = $this->keys();

        if (self::EdDSA === $this->algorithm) {
            return sodium_crypto_sign_detached($input, '' !== $private ? $private : throw new RuntimeException('No key.'));
        }

        if (!openssl_sign($input, $signature, $private, \OPENSSL_ALGO_SHA256) || !\is_string($signature)) {
            throw new RuntimeException('OpenSSL could not sign.');
        }

        return $signature;
    }

    /**
     * A sign-in answering the challenge, as `PublicKeyCredential.toJSON()` writes it.
     *
     * @param array<string, mixed>                  $clientData members that replace those of a good answer
     * @param ?callable(array<mixed>): array<mixed> $tamper     changes the answer before it is written
     *
     * @return array{json: string, clientDataJSON: string, authenticatorData: string}
     */
    public function assert(
        string $challenge,
        string $credentialId = 'credential-1',
        string $rpId = 'example.com',
        int $flags = 0x05,
        int $signCount = 1,
        array $clientData = [],
        ?string $userHandle = 'user-1',
        string $extensions = '',
        ?callable $tamper = null,
    ): array {
        $clientDataJson = json_encode($clientData + ['type' => 'webauthn.get', 'challenge' => $challenge, 'origin' => 'https://example.com', 'crossOrigin' => false], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
        $authenticatorData = hash('sha256', $rpId, true).pack('CN', $flags, $signCount).$extensions;
        $signature = $this->sign($authenticatorData.hash('sha256', $clientDataJson, true));
        $id = self::encode($credentialId);
        $answer = [
            'id' => $id,
            'rawId' => $id,
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => self::encode($clientDataJson),
                'authenticatorData' => self::encode($authenticatorData),
                'signature' => self::encode($signature),
                'userHandle' => null === $userHandle ? null : self::encode($userHandle),
            ],
            'clientExtensionResults' => [],
            'authenticatorAttachment' => 'platform',
        ];

        if (null !== $tamper) {
            $answer = $tamper($answer);
        }

        return ['json' => json_encode($answer, \JSON_THROW_ON_ERROR), 'clientDataJSON' => $clientDataJson, 'authenticatorData' => $authenticatorData];
    }

    /**
     * Base64url without padding, RFC 4648 section 5, as WebAuthn writes binary members in JSON.
     */
    public static function encode(string $bytes): string
    {
        return sodium_bin2base64($bytes, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    /**
     * The DER of a public key written in PEM.
     *
     * @throws SodiumException when the body is not base64
     */
    public static function der(mixed $pem): string
    {
        if (!\is_string($pem)) {
            throw new RuntimeException('No PEM.');
        }

        return sodium_base642bin((string) preg_replace('/-----[A-Z ]+-----|\s+/', '', $pem), \SODIUM_BASE64_VARIANT_ORIGINAL);
    }

    /**
     * @return array{string, string}
     */
    private function keys(): array
    {
        if (isset(self::$keys[$this->algorithm])) {
            return self::$keys[$this->algorithm];
        }

        if (self::EdDSA === $this->algorithm) {
            $pair = sodium_crypto_sign_keypair();

            return self::$keys[$this->algorithm] = [sodium_crypto_sign_secretkey($pair), sodium_crypto_sign_publickey($pair)];
        }

        $key = openssl_pkey_new(self::ES256 === $this->algorithm
            ? ['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']
            : ['private_key_type' => \OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);

        if (false === $key || !openssl_pkey_export($key, $private)) {
            throw new RuntimeException('OpenSSL could not make a key.');
        }

        $details = openssl_pkey_get_details($key);

        if (false === $details || !\is_string($private) || !\is_string($details['key'])) {
            throw new RuntimeException('OpenSSL could not read the key.');
        }

        return self::$keys[$this->algorithm] = [$private, $details['key']];
    }

    /**
     * @return array{x: string, y: string}
     */
    private function ec(): array
    {
        /** @var array{ec: array{x: string, y: string}} $details */
        $details = openssl_pkey_get_details($this->publicKey($this->keys()[1]));

        return ['x' => str_pad($details['ec']['x'], 32, "\x00", \STR_PAD_LEFT), 'y' => str_pad($details['ec']['y'], 32, "\x00", \STR_PAD_LEFT)];
    }

    /**
     * @return array{n: string, e: string}
     */
    private function rsa(): array
    {
        /** @var array{rsa: array{n: string, e: string}} $details */
        $details = openssl_pkey_get_details($this->publicKey($this->keys()[1]));

        return $details['rsa'];
    }

    private function publicKey(string $pem): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_get_public($pem);

        return false !== $key ? $key : throw new RuntimeException('No key.');
    }
}
