<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Google;

use Jose\Component\Core\AlgorithmManager;
use Jose\Component\Core\JWK;
use Jose\Component\KeyManagement\JWKFactory;
use Jose\Component\Signature\Algorithm\RS256;
use Jose\Component\Signature\JWSBuilder;
use Jose\Component\Signature\Serializer\CompactSerializer;
use JsonException;
use LogicException;
use Phil\WalletPasses\Exception\InvalidIdentity;
use Phil\WalletPasses\Exception\SigningFailed;
use SensitiveParameter;
use Throwable;

/**
 * The Google Cloud service account that manages the passes, read from the JSON key Google gives for it. It is added as a
 * user in the Google Pay and Wallet console.
 *
 * A key whose `token_uri` is not Google's is refused: what it signs would go elsewhere. Neither `var_dump()` nor
 * `serialize()` gives the key, and no message names it.
 */
final readonly class ServiceAccount
{
    /** Where Google gives access tokens. */
    public const string TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';

    private const int MIN_KEY_BITS = 2048;

    private function __construct(
        public string $clientEmail,
        #[SensitiveParameter]
        private JWK $privateKey,
        private ?string $keyId,
    ) {
    }

    /**
     * @throws InvalidIdentity when the text is not a service account key, or a field of it is wrong
     */
    public static function fromJson(#[SensitiveParameter] string $json): self
    {
        try {
            $key = json_decode($json, true, 8, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw InvalidIdentity::because('A service account key is a JSON object, as Google gives it.');
        }

        if (!\is_array($key) || 'service_account' !== ($key['type'] ?? null)) {
            throw InvalidIdentity::because('A service account key has "type": "service_account".');
        }

        $email = $key['client_email'] ?? null;

        if (!\is_string($email) || false === filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            throw InvalidIdentity::because('A service account key has a "client_email" address.');
        }

        $keyId = $key['private_key_id'] ?? null;

        if (null !== $keyId && (!\is_string($keyId) || 1 !== preg_match('/^[a-f0-9]{1,64}$/D', $keyId))) {
            throw InvalidIdentity::because('The "private_key_id" of a service account key is hexadecimal.');
        }

        if (self::TOKEN_ENDPOINT !== ($key['token_uri'] ?? self::TOKEN_ENDPOINT)) {
            throw InvalidIdentity::because(\sprintf('The "token_uri" of a service account key is %s.', self::TOKEN_ENDPOINT));
        }

        return new self($email, self::privateKey($key['private_key'] ?? null), $keyId);
    }

    /**
     * A JSON Web Token of these claims, signed with RS256.
     *
     * @internal
     *
     * @param array<string, mixed> $claims
     *
     * @throws SigningFailed when the key does not sign
     */
    public function sign(array $claims): string
    {
        $header = ['alg' => 'RS256', 'typ' => 'JWT'] + (null === $this->keyId ? [] : ['kid' => $this->keyId]);
        $payload = json_encode($claims, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);

        try {
            return new CompactSerializer()->serialize(new JWSBuilder(new AlgorithmManager([new RS256()]))->withPayload($payload)->addSignature($this->privateKey, $header)->build(), 0);
        } catch (Throwable) {
            // The cause is left out: it could name the key.
            throw SigningFailed::because('The key of the service account could not sign.');
        }
    }

    /**
     * @return array<string, string|null>
     */
    public function __debugInfo(): array
    {
        return ['clientEmail' => $this->clientEmail, 'privateKey' => '(hidden)', 'keyId' => $this->keyId];
    }

    /**
     * @return never
     */
    public function __serialize(): array
    {
        throw new LogicException('A service account is not serialized: keep its key where the application keeps secrets.');
    }

    private static function privateKey(#[SensitiveParameter] mixed $pem): JWK
    {
        $key = \is_string($pem) ? @openssl_pkey_get_private($pem) : false;
        $details = false === $key ? false : openssl_pkey_get_details($key);

        if (!\is_string($pem) || false === $details || \OPENSSL_KEYTYPE_RSA !== $details['type'] || $details['bits'] < self::MIN_KEY_BITS) {
            throw InvalidIdentity::because(\sprintf('The "private_key" of a service account key is an RSA private key of %d bits or more, in PEM.', self::MIN_KEY_BITS));
        }

        try {
            return new JWKFactory()->fromKey($pem, null, ['alg' => 'RS256', 'use' => 'sig']);
        } catch (Throwable) {
            throw InvalidIdentity::because('The "private_key" of the service account key cannot be read.');
        }
    }
}
