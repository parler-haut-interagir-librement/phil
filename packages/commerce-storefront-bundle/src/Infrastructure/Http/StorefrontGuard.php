<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Symfony's stateless CSRF check of every form that changes something: the token `phil_commerce_storefront`, listed
 * among FrameworkBundle's stateless ones by the bundle, so that no session is opened for a guest.
 */
final readonly class StorefrontGuard
{
    public const string TOKEN_ID = 'phil_commerce_storefront';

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
        return '' !== $token && $this->tokens->isTokenValid(new CsrfToken(self::TOKEN_ID, $token));
    }

    public function isTrustedRequest(Request $request): bool
    {
        return $request->isMethod('POST') && $this->isTrusted($request->request->getString('_token'));
    }
}
