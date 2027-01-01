<?php

declare(strict_types=1);

namespace Phil\IdentityProviderXBundle\Application;

use InvalidArgumentException;

/**
 * What the application registered at X, and what it asks of a sign-in: its client ID, whether it asks for the
 * person's name, and how long a sign-in may wait for its answer.
 */
final readonly class XSettings
{
    /** The name of the provider: the path of its routes and the key of its identities in the bundle. */
    public const string NAME = 'x';

    public const string LABEL = 'X';

    public const string AUTHORIZATION_ENDPOINT = 'https://x.com/i/oauth2/authorize';

    public const string TOKEN_ENDPOINT = 'https://api.x.com/2/oauth2/token';

    public const string PROFILE_ENDPOINT = 'https://api.x.com/2/users/me?user.fields=confirmed_email';

    public const string SCOPE = 'users.read tweet.read users.email';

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
