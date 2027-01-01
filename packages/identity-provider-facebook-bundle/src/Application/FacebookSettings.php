<?php

declare(strict_types=1);

namespace Phil\IdentityProviderFacebookBundle\Application;

use InvalidArgumentException;

/**
 * What the application registered at Facebook, and what it asks of a sign-in: its client ID, whether it asks for the
 * person's name, and how long a sign-in may wait for its answer.
 */
final readonly class FacebookSettings
{
    /** The name of the provider: the path of its routes and the key of its identities in the bundle. */
    public const string NAME = 'facebook';

    public const string LABEL = 'Facebook';

    /** The version of the Graph API every address names: without one, Facebook answers with its oldest. */
    public const string GRAPH_VERSION = 'v27.0';

    public const string AUTHORIZATION_ENDPOINT = 'https://www.facebook.com/'.self::GRAPH_VERSION.'/dialog/oauth';

    public const string TOKEN_ENDPOINT = 'https://graph.facebook.com/'.self::GRAPH_VERSION.'/oauth/access_token';

    public const string PROFILE_ENDPOINT = 'https://graph.facebook.com/'.self::GRAPH_VERSION.'/me';

    public const string SCOPE = 'openid public_profile email';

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
