<?php

declare(strict_types=1);

namespace Phil\ShareLinks;

use Phil\ShareLinks\Exception\InvalidShareLink;
use SensitiveParameter;

/**
 * Makes the tokens of the links and the keyed hashes they are looked up by. A token is 32 random bytes in base64url,
 * meant for the path of the address rather than its query, where logs and analytics keep it. The key is derived from
 * the secret for this use alone, so the token is worth nothing anywhere else, as Rails binds a `signed_id` to its
 * purpose.
 */
final readonly class TokenHasher
{
    public const int MIN_SECRET_BYTES = 32;

    private const string KEY_LABEL = 'phil_share_links.token';

    private string $key;

    /**
     * @param string $secret the application's secret; the key of the hashes is derived from it with HKDF
     *
     * @throws InvalidShareLink when the secret is shorter than 32 bytes
     */
    public function __construct(#[SensitiveParameter] string $secret)
    {
        if (\strlen($secret) < self::MIN_SECRET_BYTES) {
            throw InvalidShareLink::because(\sprintf('the secret holds at least %d bytes', self::MIN_SECRET_BYTES));
        }

        $this->key = hash_hkdf('sha256', $secret, 32, self::KEY_LABEL);
    }

    public static function generate(): string
    {
        return sodium_bin2base64(random_bytes(32), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    /**
     * Whether the bytes have the form of a token: read before any lookup, so a malformed path costs no query.
     */
    public static function isWellFormed(string $token): bool
    {
        return 1 === preg_match('/\A[A-Za-z0-9_-]{43}\z/', $token);
    }

    public function hash(#[SensitiveParameter] string $token): string
    {
        return hash_hmac('sha256', $token, $this->key);
    }
}
