<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Unit\Fixture;

use Override;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * A CSRF token manager whose only valid token is `valid`, under the token id of the management page.
 */
final class FixedTokens implements CsrfTokenManagerInterface
{
    /**
     * The ids the bundle asks tokens for: a token given for one of them is refused for another one.
     */
    private const array IDS = ['phil_share_links_manage', 'phil_share_links_password', 'phil_share_links_subscription'];

    #[Override]
    public function getToken(string $tokenId): CsrfToken
    {
        return new CsrfToken($tokenId, 'valid');
    }

    #[Override]
    public function refreshToken(string $tokenId): CsrfToken
    {
        return $this->getToken($tokenId);
    }

    #[Override]
    public function removeToken(string $tokenId): ?string
    {
        return null;
    }

    #[Override]
    public function isTokenValid(CsrfToken $token): bool
    {
        return \in_array($token->getId(), self::IDS, true) && 'valid' === $token->getValue();
    }
}
