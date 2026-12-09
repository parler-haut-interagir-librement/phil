<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Tests\Support;

use OpenSSLAsymmetricKey;
use Phil\WebauthnStepUp\Algorithm;
use RuntimeException;

/**
 * An authenticator for the tests: it holds a key of each algorithm, writes its public key as COSE and as SPKI, and
 * signs assertions the way a browser and an authenticator would.
 */
final class Authenticator
{
    /** @var array<int, array{string, string}> the private and public halves, by algorithm */
    private static array $keys = [];

    public function __construct(
        public readonly Algorithm $algorithm = Algorithm::ES256,
    ) {
    }

    public function cose(): string
    {
        [, $public] = $this->keys();

        return match ($this->algorithm) {
            Algorithm::EdDSA => CborWriter::map([1 => 1, 3 => -8, -1 => 6, -2 => CborWriter::bytes($public)]),
            Algorithm::ES256 => CborWriter::map([1 => 2, 3 => -7, -1 => 1, -2 => CborWriter::bytes($this->ec()['x']), -3 => CborWriter::bytes($this->ec()['y'])]),
            Algorithm::RS256 => CborWriter::map([1 => 3, 3 => -257, -1 => CborWriter::bytes($this->rsa()['n']), -2 => CborWriter::bytes($this->rsa()['e'])]),
        };
    }

    public function spki(): string
    {
        [, $public] = $this->keys();

        if (Algorithm::EdDSA === $this->algorithm) {
            return "\x30\x2a\x30\x05\x06\x03\x2b\x65\x70\x03\x21\x00".$public;
        }

        return self::der($public);
    }

    public function sign(string $input): string
    {
        [$private] = $this->keys();

        if (Algorithm::EdDSA === $this->algorithm) {
            return sodium_crypto_sign_detached($input, '' !== $private ? $private : throw new RuntimeException('No key.'));
        }

        if (!openssl_sign($input, $signature, $private, \OPENSSL_ALGO_SHA256) || !\is_string($signature)) {
            throw new RuntimeException('OpenSSL could not sign.');
        }

        return $signature;
    }

    /**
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

    public static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /**
     * @return array{string, string}
     */
    private function keys(): array
    {
        if (isset(self::$keys[$this->algorithm->value])) {
            return self::$keys[$this->algorithm->value];
        }

        if (Algorithm::EdDSA === $this->algorithm) {
            $pair = sodium_crypto_sign_keypair();

            return self::$keys[$this->algorithm->value] = [sodium_crypto_sign_secretkey($pair), sodium_crypto_sign_publickey($pair)];
        }

        $key = openssl_pkey_new(Algorithm::ES256 === $this->algorithm
            ? ['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']
            : ['private_key_type' => \OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);

        if (false === $key || !openssl_pkey_export($key, $private)) {
            throw new RuntimeException('OpenSSL could not make a key.');
        }

        $details = openssl_pkey_get_details($key);

        if (false === $details || !\is_string($private)) {
            throw new RuntimeException('OpenSSL could not read the key.');
        }

        return self::$keys[$this->algorithm->value] = [$private, \is_string($details['key']) ? $details['key'] : throw new RuntimeException('No key.')];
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

    /**
     * The DER of a public key written in PEM.
     */
    public static function der(mixed $pem): string
    {
        if (!\is_string($pem)) {
            throw new RuntimeException('No PEM.');
        }

        return (string) base64_decode((string) preg_replace('/-----[A-Z ]+-----|\s+/', '', $pem), true);
    }

    private function publicKey(string $pem): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_get_public($pem);

        return false !== $key ? $key : throw new RuntimeException('No key.');
    }
}
