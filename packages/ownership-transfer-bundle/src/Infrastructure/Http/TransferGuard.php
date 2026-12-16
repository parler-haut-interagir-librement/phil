<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Infrastructure\Http;

use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * The CSRF token of the bundle's forms.
 */
final readonly class TransferGuard
{
    public const string TOKEN_ID = 'phil_ownership_transfer';

    public function __construct(
        private CsrfTokenManagerInterface $tokens,
    ) {
    }

    public function token(): string
    {
        return $this->tokens->getToken(self::TOKEN_ID)->getValue();
    }

    public function isTrusted(string $token): bool
    {
        return $this->tokens->isTokenValid(new CsrfToken(self::TOKEN_ID, $token));
    }
}
