<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Support;

use Override;
use SensitiveParameter;
use Symfony\Component\Security\Csrf\Exception\TokenNotFoundException;
use Symfony\Component\Security\Csrf\TokenStorage\TokenStorageInterface;

/**
 * The CSRF tokens of one visit, without a session.
 */
final class MemoryCsrfStorage implements TokenStorageInterface
{
    /** @var array<string, string> */
    private array $tokens = [];

    #[Override]
    public function getToken(string $tokenId): string
    {
        return $this->tokens[$tokenId] ?? throw new TokenNotFoundException();
    }

    #[Override]
    public function setToken(string $tokenId, #[SensitiveParameter] string $token): void
    {
        $this->tokens[$tokenId] = $token;
    }

    #[Override]
    public function removeToken(string $tokenId): ?string
    {
        $token = $this->tokens[$tokenId] ?? null;
        unset($this->tokens[$tokenId]);

        return $token;
    }

    #[Override]
    public function hasToken(string $tokenId): bool
    {
        return isset($this->tokens[$tokenId]);
    }
}
