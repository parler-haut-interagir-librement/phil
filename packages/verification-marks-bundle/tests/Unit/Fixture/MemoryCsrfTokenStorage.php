<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Unit\Fixture;

use Override;
use SensitiveParameter;
use Symfony\Component\Security\Csrf\TokenStorage\TokenStorageInterface;

/**
 * The CSRF tokens of one test, kept in an array as a session would keep them.
 */
final class MemoryCsrfTokenStorage implements TokenStorageInterface
{
    /** @var array<string, string> */
    private array $tokens = [];

    #[Override]
    public function getToken(string $tokenId): string
    {
        return $this->tokens[$tokenId] ?? '';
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
