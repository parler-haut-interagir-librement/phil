<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Infrastructure\Http;

use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * The CSRF token of the offer's form, and the page a visitor is sent back to once they answered it.
 */
final readonly class OfferGuard
{
    public const string TOKEN_ID = 'phil_timezone_display_offer';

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

    /**
     * The path the form names to come back to, when it is a path of this site; the home page otherwise.
     *
     * A target that starts with `//` or `/\` would leave the site, as browsers read both as another host; a control
     * character could split the `Location` header.
     */
    public static function target(string $target): string
    {
        return 1 === preg_match('#^/(?![/\\\\])[^\x00-\x1F\x7F]*$#D', $target) ? $target : '/';
    }
}
