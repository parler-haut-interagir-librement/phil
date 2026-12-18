<?php

declare(strict_types=1);

namespace Phil\Url;

use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Exception\UrlException;

/**
 * Where a form may send its visitor once it is sent: the `_target_path`, `next` or `return` a request names, followed
 * only to the site's own pages or to the origins the application trusts — never to whatever address the request
 * carries, the open redirect a phishing message uses to borrow the site's name (OWASP ASVS 5.1.5).
 *
 * The target is resolved against the page it was sent from, exactly as the browser will resolve the `Location` header:
 * `/account`, `account` and `?tab=2` stay on that page's origin; `//evil.example`, `/\evil.example`, `/\t/evil.example`,
 * `https:evil.example` or `javascript:` leave it, and are refused unless they land on a trusted origin. An origin
 * matches whole — scheme, host and port —: `https://example.com` trusts neither `http://example.com` nor
 * `https://shop.example.com`.
 */
final readonly class TrustedRedirects
{
    /** @var array<string, int> the origins, as keys */
    private array $origins;

    /**
     * @param list<string> $origins        the other origins the site sends its visitors to, `https://shop.example.com`
     * @param bool         $allowLocalhost as for `Url::fromString()`
     *
     * @throws InvalidUrl when an origin has a path, a query or a fragment, or is no address `Url` accepts
     */
    public function __construct(array $origins = [], private bool $allowLocalhost = false)
    {
        $trusted = [];

        foreach ($origins as $origin) {
            $url = Url::fromString($origin, $allowLocalhost);

            if ('/' !== $url->path || null !== $url->query || null !== $url->fragment) {
                throw InvalidUrl::trustedOrigin($origin);
            }

            $trusted[] = $url->origin();
        }

        $this->origins = array_flip($trusted);
    }

    /**
     * The address the visitor may be sent to, or `null` when the target leaves the page's origin for one not trusted,
     * or is no address.
     *
     * @param Url $from the page the form was sent from, which a relative target is resolved against
     */
    public function target(string $target, Url $from): ?Url
    {
        try {
            $url = $from->resolve($target, $this->allowLocalhost);
        } catch (UrlException) {
            return null;
        }

        return $url->origin() === $from->origin() || isset($this->origins[$url->origin()]) ? $url : null;
    }

    /**
     * The target when it is trusted, the fallback otherwise: `$redirects->targetOr($request->query->get('next'),
     * $page, $home)`.
     */
    public function targetOr(?string $target, Url $from, Url $fallback): Url
    {
        return null === $target ? $fallback : $this->target($target, $from) ?? $fallback;
    }

    /**
     * Whether an absolute address is on the trusted origins, for an `Access-Control-Allow-Origin` or a `postMessage`.
     */
    public function trusts(Url $url): bool
    {
        return isset($this->origins[$url->origin()]);
    }
}
