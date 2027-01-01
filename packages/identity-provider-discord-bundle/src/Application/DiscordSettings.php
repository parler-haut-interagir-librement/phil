<?php

declare(strict_types=1);

namespace Phil\IdentityProviderDiscordBundle\Application;

use InvalidArgumentException;

/**
 * What the application registered at Discord, and what it asks of a sign-in: its client ID, whether it asks for the
 * person's name, and how long a sign-in may wait for its answer.
 */
final readonly class DiscordSettings
{
    /** The name of the provider: the path of its routes and the key of its identities in the bundle. */
    public const string NAME = 'discord';

    public const string LABEL = 'Discord';

    /** The `iss` of every authorization answer (RFC 9207). */
    public const string ISSUER = 'https://discord.com';

    public const string AUTHORIZATION_ENDPOINT = 'https://discord.com/oauth2/authorize';

    public const string TOKEN_ENDPOINT = 'https://discord.com/api/v10/oauth2/token';

    public const string PROFILE_ENDPOINT = 'https://discord.com/api/v10/users/@me';

    public const string SCOPE = 'identify email';

    public function __construct(
        public string $clientId,
        public bool $requestProfile = false,
        public int $attemptLifetime = 600,
    ) {
        if ('' === $clientId || \strlen($clientId) > 255) {
            throw new InvalidArgumentException('The client ID is 1 to 255 bytes.');
        }

        if ($attemptLifetime < 60 || $attemptLifetime > 3600) {
            throw new InvalidArgumentException('A sign-in waits 60 to 3600 seconds for its answer.');
        }
    }
}
