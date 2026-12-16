<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application\Oidc;

use Phil\IdentityProviderBundle\Application\Exception\OAuthError;
use Phil\IdentityProviderBundle\Domain\Oidc\Scopes;

/**
 * What a token exchange (RFC 8693) may ask: access tokens only, exchanged and issued, and no more scopes than the token
 * exchanged, never `offline_access`, since no refresh token is issued.
 */
final class ExchangeRules
{
    public const string ACCESS_TOKEN = 'urn:ietf:params:oauth:token-type:access_token';

    /**
     * @throws OAuthError `invalid_request` for another type, or an actor token without its type or a type without one
     */
    public static function checkTypes(string $subjectTokenType, bool $actorToken, ?string $actorTokenType, ?string $requestedTokenType): void
    {
        if (self::ACCESS_TOKEN !== $subjectTokenType || $actorToken !== (null !== $actorTokenType) || !\in_array($actorTokenType, [null, self::ACCESS_TOKEN], true) || !\in_array($requestedTokenType, [null, self::ACCESS_TOKEN], true)) {
            throw OAuthError::invalidRequest('Only access tokens are exchanged and issued; an actor token comes with its type.');
        }
    }

    /**
     * @param list<string> $granted the scopes of the token exchanged
     *
     * @return list<string>
     *
     * @throws OAuthError `invalid_scope` for a scope the token does not carry
     */
    public static function scopes(array $granted, ?string $scope): array
    {
        $scopes = array_values(array_diff($granted, ['offline_access']));

        if (null === $scope) {
            return $scopes;
        }

        $asked = Scopes::split($scope);

        return [] === array_diff($asked, $scopes) ? $asked : throw OAuthError::invalidScope('An exchange cannot widen the scope.');
    }
}
