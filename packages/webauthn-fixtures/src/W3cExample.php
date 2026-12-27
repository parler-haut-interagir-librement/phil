<?php

declare(strict_types=1);

namespace Phil\WebauthnFixtures;

/**
 * An example of the "Test Vectors" of WebAuthn Level 3: a registration and a sign-in with the same credential, written
 * by the W3C and not by this package, so that a reader and a writer wrong in the same way do not agree. The
 * challenges are in base64url, as a relying party issues them; every other value is raw bytes.
 *
 * The flags vary from one example to the next: some do not verify the user. The counters stay at zero.
 */
final readonly class W3cExample
{
    public const string RP_ID = 'example.org';

    public const string ORIGIN = 'https://example.org';

    private const string FILE = __DIR__.'/../resources/w3c/test-vectors.json';

    private function __construct(
        public string $registrationChallenge,
        public string $registrationClientData,
        public string $attestationObject,
        public string $credentialId,
        public string $assertionChallenge,
        public string $assertionClientData,
        public string $authenticatorData,
        public string $signature,
    ) {
    }

    /**
     * Every example, by the end of its anchor in the recommendation, such as `none-es256` or `none-es256-topOrigin`.
     *
     * @return array<string, self>
     */
    public static function all(): array
    {
        return array_map(static fn (array $example): self => new self(
            Authenticator::encode(sodium_hex2bin($example['registration']['challenge'])),
            sodium_hex2bin($example['registration']['clientDataJSON']),
            sodium_hex2bin($example['registration']['attestationObject']),
            sodium_hex2bin($example['registration']['credential_id']),
            Authenticator::encode(sodium_hex2bin($example['authentication']['challenge'])),
            sodium_hex2bin($example['authentication']['clientDataJSON']),
            sodium_hex2bin($example['authentication']['authenticatorData']),
            sodium_hex2bin($example['authentication']['signature']),
        ), self::read()['examples']);
    }

    /**
     * The certificate, in DER, of the root the attestation statements of the examples chain to.
     */
    public static function attestationRoot(): string
    {
        return sodium_hex2bin(self::read()['attestation_ca_cert']);
    }

    /**
     * @return array{attestation_ca_cert: string, examples: array<string, array{registration: array{challenge: string, credential_id: string, clientDataJSON: string, attestationObject: string}, authentication: array{challenge: string, clientDataJSON: string, authenticatorData: string, signature: string}}>}
     */
    private static function read(): array
    {
        /** @var array{attestation_ca_cert: string, examples: array<string, array{registration: array{challenge: string, credential_id: string, clientDataJSON: string, attestationObject: string}, authentication: array{challenge: string, clientDataJSON: string, authenticatorData: string, signature: string}}>} */
        return json_decode((string) file_get_contents(self::FILE), true, flags: \JSON_THROW_ON_ERROR);
    }
}
