<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Infrastructure\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Symfony's stateless CSRF check of the bundle's forms: the token `phil_digital_downloads`, listed among
 * FrameworkBundle's stateless ones by the bundle, so that no session is opened for a visitor without an account.
 */
final readonly class DownloadsGuard
{
    public const string TOKEN_ID = 'phil_digital_downloads';

    public function __construct(
        private CsrfTokenManagerInterface $tokens,
    ) {
    }

    public function token(): string
    {
        return $this->tokens->getToken(self::TOKEN_ID)->getValue();
    }

    public function isTrustedRequest(Request $request): bool
    {
        $token = $request->request->getString('_token');

        return $request->isMethod('POST') && '' !== $token && $this->tokens->isTokenValid(new CsrfToken(self::TOKEN_ID, $token));
    }
}
