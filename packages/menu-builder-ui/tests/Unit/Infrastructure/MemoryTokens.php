<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Unit\Infrastructure;

use Override;
use SensitiveParameter;
use Symfony\Component\Security\Csrf\TokenStorage\TokenStorageInterface;

final class MemoryTokens implements TokenStorageInterface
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
