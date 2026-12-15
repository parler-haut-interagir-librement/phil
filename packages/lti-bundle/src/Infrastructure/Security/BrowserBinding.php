<?php

declare(strict_types=1);

namespace Phil\LtiBundle\Infrastructure\Security;

use Phil\Lti\Security\LoginState;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The cookie that binds a launch to the browser that started its login: one per state, so that launches started in
 * several tabs do not replace each other, named after the SHA-256 of the state and holding its browser binding until
 * the state expires.
 *
 * `__Host-` keeps the cookie on the origin of the tool, over HTTPS (browsers count `localhost` as secure).
 * `SameSite=None` lets the platform's cross-site `form_post` carry it, and `Partitioned` (CHIPS) keeps it available
 * when the platform frames the tool and the browser blocks the cookies of third parties.
 *
 * @internal
 */
final class BrowserBinding
{
    public const string COOKIE_PREFIX = '__Host-phil_lti_';

    public static function cookieName(string $state): string
    {
        return self::COOKIE_PREFIX.substr(hash('sha256', $state), 0, 32);
    }

    public static function cookie(LoginState $state): Cookie
    {
        return Cookie::create(self::cookieName($state->state), $state->browserBinding, $state->expiresAt, '/', null, true, true, false, Cookie::SAMESITE_NONE, true);
    }

    /**
     * The binding the browser of the launch holds for the state, empty when it holds none.
     */
    public static function of(Request $request, string $state): string
    {
        $binding = $request->cookies->get(self::cookieName($state));

        return \is_string($binding) ? $binding : '';
    }

    /**
     * Removes the cookie of a state the launch took: the state is used once, its binding is no longer needed.
     */
    public static function clear(Response $response, string $state): void
    {
        $response->headers->clearCookie(self::cookieName($state), '/', null, true, true, Cookie::SAMESITE_NONE, true);
    }
}
