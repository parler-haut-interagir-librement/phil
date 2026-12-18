<?php

declare(strict_types=1);

namespace Phil\McpBundle\Infrastructure\Security;

use Override;
use Phil\ApiKeysBundle\Infrastructure\Security\ApiTokenHandler;
use Phil\McpBundle\Application\Contract\CallerResolver;
use Phil\McpBundle\Domain\Caller;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Authenticator\AccessTokenAuthenticator;

/**
 * The caller of a request an access token authenticated, with the scopes it was granted: `api_token:` and the token's
 * id for phil/api-keys-bundle, `oauth:` and the account for an OAuth 2.1 access token of Symfony's `access_token`
 * authenticator. Either acts for the account signed in by the token, its owner. A server over STDIO, run from the
 * console by the site's operator, gets the scopes the configuration grants it; any other request — unauthenticated,
 * or signed in otherwise than by an access token — gets nobody.
 */
final readonly class TokenCallerResolver implements CallerResolver
{
    public const string TOKEN_PREFIX = 'api_token:';

    public const string OAUTH_PREFIX = 'oauth:';

    public const string LOCAL = 'local';

    /**
     * @param list<string> $localScopes the scopes of the console's operator; none by default
     */
    public function __construct(
        private ?TokenStorageInterface $tokens = null,
        private array $localScopes = [],
        private string $sapi = \PHP_SAPI,
    ) {
    }

    #[Override]
    public function current(): ?Caller
    {
        $token = $this->tokens?->getToken();

        if ($token instanceof TokenInterface && $token->hasAttribute(ApiTokenHandler::TOKEN_ID_ATTRIBUTE)) {
            $id = $token->getAttribute(ApiTokenHandler::TOKEN_ID_ATTRIBUTE);
            $scopes = $token->hasAttribute(AccessTokenAuthenticator::SCOPE_ATTRIBUTE) ? $token->getAttribute(AccessTokenAuthenticator::SCOPE_ATTRIBUTE) : [];

            return \is_string($id) ? new Caller(self::TOKEN_PREFIX.$id, $this->strings($scopes), $this->owner($token)) : null;
        }

        // Only the access token authenticator sets the scopes: a session signed in by a form is no caller.
        if ($token instanceof TokenInterface && $token->hasAttribute(AccessTokenAuthenticator::SCOPE_ATTRIBUTE)) {
            $owner = $this->owner($token);

            return null === $owner ? null : new Caller(self::OAUTH_PREFIX.$owner, $this->strings($token->getAttribute(AccessTokenAuthenticator::SCOPE_ATTRIBUTE)), $owner);
        }

        if (!$token instanceof TokenInterface && 'cli' === $this->sapi && [] !== $this->localScopes) {
            return new Caller(self::LOCAL, $this->localScopes);
        }

        return null;
    }

    private function owner(TokenInterface $token): ?string
    {
        $owner = $token->getUserIdentifier();

        return '' === $owner ? null : $owner;
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $values): array
    {
        return \is_array($values) ? array_values(array_filter($values, \is_string(...))) : [];
    }
}
