<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Infrastructure\Http;

use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * The CSRF token of the member's forms. The guardian's form needs none: it posts the confirmation token, a secret a
 * forged form cannot hold.
 */
final readonly class FormGuard
{
    public const string TOKEN_ID = 'phil_guardian_consent';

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
