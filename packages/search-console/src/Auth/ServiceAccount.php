<?php

declare(strict_types=1);

namespace Phil\SearchConsole\Auth;

use JsonException;
use LogicException;
use Override;
use Phil\SearchConsole\Contract\TokenGrantInterface;
use Phil\SearchConsole\Exception\InvalidCredentials;
use SensitiveParameter;

/**
 * A Google Cloud service account, read from the JSON key Google gives for it, which the site owner adds as a user of
 * the property in Search Console. Each token request carries an assertion signed with its key (RFC 7523, RS256), for
 * the `webmasters.readonly` scope only, valid one hour.
 *
 * A key whose `token_uri` is not Google's token endpoint is refused: its assertion would go elsewhere. The private key
 * is never shown: neither `var_dump()` nor `serialize()` gives it, and no message names it.
 */
final readonly class ServiceAccount implements TokenGrantInterface
{
    private const int LIFETIME = 3600;

    private function __construct(
        public string $clientEmail,
        #[SensitiveParameter]
        private string $privateKey,
        private ?string $keyId,
        private ?string $subject,
    ) {
    }

    /**
     * @param string|null $subject the address of a Google Workspace user the account acts as, by domain-wide
     *                             delegation; null for the account itself
     *
     * @throws InvalidCredentials when the text is no service account key, or a field is wrong
     */
    public static function fromJson(#[SensitiveParameter] string $json, ?string $subject = null): self
    {
        try {
            $key = json_decode($json, true, 8, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidCredentials('A service account key is a JSON object, as Google gives it.');
        }

        if (!\is_array($key) || 'service_account' !== ($key['type'] ?? null)) {
            throw new InvalidCredentials('A service account key has "type": "service_account".');
        }

        $email = $key['client_email'] ?? null;

        if (!\is_string($email) || !self::isEmail($email)) {
            throw new InvalidCredentials('A service account key has a "client_email" address.');
        }

        if (null !== $subject && !self::isEmail($subject)) {
            throw new InvalidCredentials('The subject of a delegation is an email address.');
        }

        $keyId = $key['private_key_id'] ?? null;

        if (null !== $keyId && (!\is_string($keyId) || 1 !== preg_match('/^[a-f0-9]{1,64}$/D', $keyId))) {
            throw new InvalidCredentials('The "private_key_id" of a service account key is hexadecimal.');
        }

        $tokenUri = $key['token_uri'] ?? GoogleTokens::ENDPOINT;

        if (GoogleTokens::ENDPOINT !== $tokenUri) {
            throw new InvalidCredentials(\sprintf('The "token_uri" of a service account key is %s.', GoogleTokens::ENDPOINT));
        }

        $privateKey = $key['private_key'] ?? null;
        $details = \is_string($privateKey) ? self::details($privateKey) : [];

        if (!\is_string($privateKey) || \OPENSSL_KEYTYPE_RSA !== ($details['type'] ?? null) || $details['bits'] < 2048) {
            throw new InvalidCredentials('The "private_key" of a service account key is an RSA private key of 2,048 bits or more, in PEM.');
        }

        return new self($email, $privateKey, $keyId, $subject);
    }

    #[Override]
    public function tokenRequest(int $now): array
    {
        return ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $this->assertion($now)];
    }

    /**
     * The signed assertion: a JSON Web Token whose issuer is the account, whose audience is Google's token endpoint.
     */
    public function assertion(int $now): string
    {
        $header = ['alg' => 'RS256', 'typ' => 'JWT'] + (null === $this->keyId ? [] : ['kid' => $this->keyId]);
        $claims = ['iss' => $this->clientEmail, 'scope' => GoogleTokens::SCOPE, 'aud' => GoogleTokens::ENDPOINT, 'iat' => $now, 'exp' => $now + self::LIFETIME] + (null === $this->subject ? [] : ['sub' => $this->subject]);
        $input = $this->encode($header).'.'.$this->encode($claims);
        openssl_sign($input, $signature, $this->privateKey, \OPENSSL_ALGO_SHA256);
        \assert(\is_string($signature));

        return $input.'.'.$this->base64Url($signature);
    }

    /**
     * @return array<string, string|null>
     */
    public function __debugInfo(): array
    {
        return ['clientEmail' => $this->clientEmail, 'privateKey' => '(hidden)', 'keyId' => $this->keyId, 'subject' => $this->subject];
    }

    /**
     * @return never
     */
    public function __serialize(): array
    {
        throw new LogicException('A service account is not serialized: keep its key where the application keeps secrets.');
    }

    private static function isEmail(string $email): bool
    {
        return 1 === preg_match('/^[A-Za-z0-9._%+-]{1,64}@[A-Za-z0-9-]{1,63}(?:\.[A-Za-z0-9-]{1,63}){1,8}$/D', $email);
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function details(string $pem): array
    {
        $key = openssl_pkey_get_private($pem);
        $details = false === $key ? false : openssl_pkey_get_details($key);

        return false === $details ? [] : $details;
    }

    /**
     * @param array<string, int|string> $part
     */
    private function encode(array $part): string
    {
        return $this->base64Url(json_encode($part, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES));
    }

    private function base64Url(string $bytes): string
    {
        return sodium_bin2base64($bytes, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }
}
