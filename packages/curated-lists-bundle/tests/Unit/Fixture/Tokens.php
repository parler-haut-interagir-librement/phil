<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Unit\Fixture;

use Override;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * One known token per identifier, and how many were given: each would open a session.
 */
final class Tokens implements CsrfTokenManagerInterface
{
    public int $given = 0;

    #[Override]
    public function getToken(string $tokenId): CsrfToken
    {
        ++$this->given;

        return new CsrfToken($tokenId, 'token-of-'.$tokenId);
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
        return 'token-of-'.$token->getId() === $token->getValue();
    }
}
