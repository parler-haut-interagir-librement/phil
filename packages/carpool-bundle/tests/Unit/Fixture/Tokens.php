<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * One token per identifier, `token-<identifier>`.
 */
final class Tokens implements CsrfTokenManagerInterface
{
    /** What someone else does while the form is sent, once. */
    public ?Closure $meanwhile = null;

    #[Override]
    public function getToken(string $tokenId): CsrfToken
    {
        return new CsrfToken($tokenId, 'token-'.$tokenId);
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
        $meanwhile = $this->meanwhile;
        $this->meanwhile = null;

        if ($meanwhile instanceof Closure) {
            $meanwhile();
        }

        return 'token-'.$token->getId() === $token->getValue();
    }
}
