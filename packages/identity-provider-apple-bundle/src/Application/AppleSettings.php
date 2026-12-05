<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application;

use InvalidArgumentException;

/**
 * What the application registered at Apple, and what it asks of a sign-in: its Services ID — the client ID of the web
 * sign-in —, the team and the key that sign its client secret, the scopes it asks for, the leeway of the clocks and how
 * long a sign-in may wait for its answer; and Apple's own constants.
 */
final readonly class AppleSettings
{
    /** The name of the provider: the path of its routes and the key of its identities in the bundle. */
    public const string NAME = 'apple';

    public const string LABEL = 'Apple';

    /** The issuer of Apple's ID tokens and notifications, and the audience of a client secret. */
    public const string ISSUER = 'https://appleid.apple.com';

    public const string DISCOVERY_URL = 'https://appleid.apple.com/.well-known/openid-configuration';

    /**
     * Apple's signing keys, read at this fixed address rather than through discovery, so that a notification does not
     * depend on discovery while Apple is unreachable.
     */
    public const string KEYS_URL = 'https://appleid.apple.com/auth/keys';

    /** The domain of the private relay addresses Apple hands out in place of the person's own. */
    public const string PRIVATE_RELAY_DOMAIN = 'privaterelay.appleid.com';

    /** The domains whose addresses Apple is the authority of: the private relay and Apple's own mail. */
    public const array AUTHORITATIVE_DOMAINS = [self::PRIVATE_RELAY_DOMAIN, 'icloud.com', 'me.com', 'mac.com'];

    /** The scopes Apple offers the web sign-in. */
    public const array SCOPES = ['name', 'email'];

    /** A team ID and a key ID: ten uppercase letters or digits. */
    private const string APPLE_ID = '/^[A-Z0-9]{10}$/D';

    /**
     * @param list<string> $scopes the scopes asked for, among `name` and `email`
     */
    public function __construct(
        public string $servicesId,
        public string $teamId,
        public string $keyId,
        public array $scopes = self::SCOPES,
        public int $clockSkew = 60,
        public int $attemptLifetime = 600,
    ) {
        if (1 !== preg_match('/^[\x21-\x7e]{1,255}$/D', $servicesId)) {
            throw new InvalidArgumentException('The Services ID is 1 to 255 printable ASCII characters.');
        }

        if (1 !== preg_match(self::APPLE_ID, $teamId) || 1 !== preg_match(self::APPLE_ID, $keyId)) {
            throw new InvalidArgumentException('The team ID and the key ID are ten uppercase letters or digits.');
        }

        if ($scopes !== array_unique($scopes) || [] !== array_diff($scopes, self::SCOPES)) {
            throw new InvalidArgumentException('The scopes are "name" and "email", each once at most.');
        }

        if ($clockSkew < 0 || $clockSkew > 300) {
            throw new InvalidArgumentException('The clock skew is 0 to 300 seconds.');
        }

        if ($attemptLifetime < 60 || $attemptLifetime > 3600) {
            throw new InvalidArgumentException('A sign-in waits 60 to 3600 seconds for its answer.');
        }
    }

    /**
     * The `scope` of the authorization request; null when none is asked for.
     */
    public function scope(): ?string
    {
        return [] === $this->scopes ? null : implode(' ', $this->scopes);
    }

    public function asksName(): bool
    {
        return \in_array('name', $this->scopes, true);
    }
}
