<?php

declare(strict_types=1);

namespace Phil\WebauthnFixtures;

use BackedEnum;
use InvalidArgumentException;
use RuntimeException;
use SodiumException;

/**
 * An authenticator that holds a key of one algorithm — ES256, RS256 or EdDSA —, writes its public key as COSE and as
 * SPKI, and answers a sign-in as a browser serializes it, with any part of the answer replaced or tampered with. The
 * keys are shared, made once per algorithm and process, since RSA keys are slow to generate; an authenticator made with
 * `shared: false` has a key of its own, for a test that needs two keys of one algorithm.
 */
final class Authenticator
{
    /** COSE algorithm identifiers (IANA COSE Algorithms registry). */
    public const int ES256 = -7;

    public const int RS256 = -257;

    public const int EdDSA = -8;

    public readonly int $algorithm;

    /** @var array<int, array{non-empty-string, string}> the private and public halves, by algorithm */
    private static array $keys = [];

    /** @var ?array{non-empty-string, string} */
    private ?array $ownKeys = null;

    /**
     * @param int|BackedEnum $algorithm a COSE identifier, or an enum backed by one
     */
    public function __construct(
        int|BackedEnum $algorithm = self::ES256,
        private readonly bool $shared = true,
    ) {
        $identifier = $algorithm instanceof BackedEnum ? $algorithm->value : $algorithm;

        $this->algorithm = \in_array($identifier, [self::ES256, self::RS256, self::EdDSA], true)
            ? $identifier
            : throw new InvalidArgumentException('ES256 (-7), RS256 (-257) or EdDSA (-8).');
    }

    public function cose(): string
    {
        if (self::EdDSA === $this->algorithm) {
            return CoseKey::okp($this->keys()[1]);
        }

        $key = OpenSsl::publicKey($this->keys()[1]);

        return self::ES256 === $this->algorithm ? CoseKey::ec2(...OpenSsl::point($key)) : CoseKey::rsa(...OpenSsl::rsa($key));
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

        return self::EdDSA === $this->algorithm ? sodium_crypto_sign_detached($input, $private) : OpenSsl::sign($input, $private);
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
     * @return array{non-empty-string, string} the private half, a PEM or an Ed25519 secret key, and the public half
     */
    private function keys(): array
    {
        return $this->shared ? self::$keys[$this->algorithm] ??= $this->generate() : $this->ownKeys ??= $this->generate();
    }

    /**
     * @return array{non-empty-string, string}
     */
    private function generate(): array
    {
        if (self::EdDSA === $this->algorithm) {
            $pair = sodium_crypto_sign_keypair();

            return [sodium_crypto_sign_secretkey($pair), sodium_crypto_sign_publickey($pair)];
        }

        [$private, $key] = OpenSsl::make(self::ES256 === $this->algorithm
            ? ['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']
            : ['private_key_bits' => 2048]); // RSA, OpenSSL's default type

        return [$private, OpenSsl::publicPem($key)];
    }
}
