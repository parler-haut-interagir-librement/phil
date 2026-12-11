<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Infrastructure\Key;

use Override;
use Phil\RateLimitBundle\Application\Contract\KeyResolver;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Request;

/**
 * The `token` strategy: the access token of an application or a device, as it comes in `Authorization: Bearer` (RFC
 * 6750 § 2.1) — `token:` and the HMAC-SHA-256 of the token under the bundle's secret, so that the storage never holds a
 * token that would open the API. The token is hashed as it is, its case kept: it is opaque, never normalized.
 *
 * The token is counted before the firewall reads it, valid or not: a client that makes up a new token for each request
 * escapes this key, which is why a `token` rule goes with an `ip` rule. A request without a bearer token has no key.
 */
final readonly class TokenKey implements KeyResolver
{
    /** The usage label the key is derived under, by HKDF-SHA256, from the secret given. */
    public const string USAGE = 'phil_rate_limit.token_key';

    /** The key of this usage alone: no other usage of the same secret gives the same hash. */
    private string $key;

    public function __construct(
        #[SensitiveParameter]
        string $secret,
    ) {
        $this->key = hash_hkdf('sha256', $secret, 32, self::USAGE);
    }

    #[Override]
    public function keyOf(Request $request): ?string
    {
        $authorization = $request->headers->get('Authorization');

        // The scheme is case-insensitive (RFC 9110 § 11.1); the b64token of RFC 6750 § 2.1 holds no white space.
        if (null === $authorization || 1 !== preg_match('/^Bearer +(\S++) *$/iD', $authorization, $match)) {
            return null;
        }

        return 'token:'.hash_hmac('sha256', $match[1], $this->key);
    }
}
