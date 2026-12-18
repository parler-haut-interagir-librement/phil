<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle\Infrastructure\Http;

use Phil\HttpCacheTagsBundle\Application\ContextFingerprint;
use Phil\HttpCacheTagsBundle\Domain\Exception\UndeclaredContextValue;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Keeps the context fingerprint in a cookie the cache in front adds to its key: set when the visitor's contexts
 * leave their defaults or change, cleared when they come back to them, untouched otherwise.
 *
 * A response that sets or clears the cookie is made private: a shared cache that kept it would hand the cookie, and
 * the context, to every visitor after. So is a response rendered in a context value nobody declared, which belongs to
 * no variant.
 */
final readonly class ContextCookieListener
{
    public function __construct(
        private ContextFingerprint $fingerprint,
        private string $cookie = 'phil_cache_context',
    ) {
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $response = $event->getResponse();

        try {
            $fingerprint = $this->fingerprint->current();
        } catch (UndeclaredContextValue) {
            $this->unshare($response);

            return;
        }

        $sent = $request->cookies->all()[$this->cookie] ?? null;

        // The fingerprint is an HMAC: compared in constant time, a client cannot learn it byte by byte.
        if (null === $fingerprint ? null === $sent : \is_string($sent) && hash_equals($fingerprint, $sent)) {
            return;
        }

        if (null === $fingerprint) {
            $response->headers->clearCookie($this->cookie, secure: $request->isSecure(), sameSite: Cookie::SAMESITE_LAX);
        } else {
            // A session cookie, HttpOnly and SameSite=Lax by Symfony's defaults.
            $response->headers->setCookie(Cookie::create($this->cookie, $fingerprint, secure: $request->isSecure()));
        }

        $this->unshare($response);
    }

    private function unshare(Response $response): void
    {
        $response->setPrivate();
        $response->headers->removeCacheControlDirective('s-maxage');
    }
}
