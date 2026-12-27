<?php

declare(strict_types=1);

namespace Phil\IdentityClientBundle\Infrastructure\Security;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

/**
 * The attributes the session's security token carries: those of the `oidc_login` authenticator, and the bundle's.
 */
final class TokenAttribute
{
    public const string ID_TOKEN = 'oidc_id_token';

    public const string ACCESS_TOKEN = 'oauth2_access_token';

    public const string REFRESH_TOKEN = 'oauth2_refresh_token';

    public const string ACCESS_TOKEN_EXPIRES_AT = 'oauth2_access_token_expires_at';

    public const string PROVIDER_SESSION = 'oidc_sid';

    public const string ASSURANCE = 'oidc_acr';

    public const string SESSION_STARTED_AT = 'phil_identity_client_session_started_at';

    /** When the application last signed the user in, which the replay floor is compared with. */
    public const string SIGNED_IN_AT = 'phil_identity_client_signed_in_at';

    /** When the provider authenticated the user, as it states it; absent when it does not say. */
    public const string AUTHENTICATED_AT = 'phil_identity_client_authenticated_at';

    /**
     * When `phil/saml-sp-bundle` last signed the user in. Apart from {@see self::SESSION_STARTED_AT}, which marks the
     * sessions of the OpenID Connect provider.
     */
    public const string SAML_SIGNED_IN_AT = 'phil_identity_client_saml_signed_in_at';

    /** The key of the identity provider, as `phil/saml-sp-bundle` names it. */
    public const string SAML_IDENTITY_PROVIDER = 'phil_saml_sp.identity_provider';

    /** The subject of who acts for the user, as the provider names them; absent when the user acts for themselves. */
    public const string ACTOR = 'phil_identity_client_actor';

    /** The issuer {@see self::ACTOR} belongs to, when the provider gives it. */
    public const string ACTOR_ISSUER = 'phil_identity_client_actor_issuer';

    /**
     * The attributes a refresh can change.
     */
    public const array REFRESHED = [self::ID_TOKEN, self::ACCESS_TOKEN, self::REFRESH_TOKEN, self::ACCESS_TOKEN_EXPIRES_AT, self::PROVIDER_SESSION];

    public static function string(TokenInterface $token, string $name): ?string
    {
        $value = $token->hasAttribute($name) ? $token->getAttribute($name) : null;

        return \is_string($value) && '' !== $value ? $value : null;
    }

    public static function integer(TokenInterface $token, string $name): ?int
    {
        $value = $token->hasAttribute($name) ? $token->getAttribute($name) : null;

        return is_numeric($value) ? (int) $value : null;
    }
}
