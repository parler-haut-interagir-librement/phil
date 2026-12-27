<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Infrastructure\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Refuses a language posted from another site, by the headers the browser alone writes: `Sec-Fetch-Site`, else `Origin`.
 * A request with neither is refused.
 *
 * A CSRF token would start a session for every visitor who sees the switcher, and take each page out of the shared
 * caches; what is protected here is the language of a page.
 */
final readonly class SameOriginGuard
{
    private function __construct()
    {
    }

    /**
     * @throws AccessDeniedHttpException when the form was not posted from this site
     */
    public static function assert(Request $request): void
    {
        $site = $request->headers->get('Sec-Fetch-Site');
        $isTrusted = null === $site ? $request->headers->get('Origin') === $request->getSchemeAndHttpHost() : 'same-origin' === $site;

        if (!$isTrusted) {
            throw new AccessDeniedHttpException('The language was not chosen from this site.');
        }
    }
}
