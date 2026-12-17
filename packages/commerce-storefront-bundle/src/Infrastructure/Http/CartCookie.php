<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Http;

use DateTimeImmutable;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The cookie that holds a browser's cart token: `HttpOnly`, `Secure` unless the application turns it off for a local
 * server, `SameSite=Lax`, on the whole site, for as long as an idle cart is kept.
 */
final readonly class CartCookie
{
    public const string DEFAULT_NAME = 'phil_cart';

    public function __construct(
        private string $name = self::DEFAULT_NAME,
        private bool $secure = true,
        private int $days = 30,
    ) {
    }

    public function token(Request $request): ?string
    {
        $token = $request->cookies->get($this->name);

        return \is_string($token) && '' !== $token ? $token : null;
    }

    public function attach(Response $response, #[SensitiveParameter] string $token, DateTimeImmutable $now): void
    {
        $response->headers->setCookie(Cookie::create(
            $this->name,
            $token,
            $now->modify(\sprintf('+%d days', $this->days)),
            '/',
            null,
            $this->secure,
            true,
            false,
            Cookie::SAMESITE_LAX,
        ));
    }
}
