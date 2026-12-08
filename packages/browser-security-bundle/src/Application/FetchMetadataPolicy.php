<?php

declare(strict_types=1);

namespace Phil\BrowserSecurityBundle\Application;

/**
 * The resource isolation policy of Fetch Metadata (W3C Fetch Metadata Request Headers): a request a browser sends from
 * another site is accepted only as a navigation, a link followed or an address typed, never as a form posted, a
 * fetch, an image or a script loaded from that site.
 *
 * A request without `Sec-Fetch-Site` comes from a client that is no browser, or from one too old to send it: there is
 * nothing to judge, and it passes. A browser never lets a page write a `Sec-` header, so its value is the browser's.
 */
final readonly class FetchMetadataPolicy
{
    /** The navigations a page cannot hide inside itself: `object` and `embed` load the target as a resource. */
    private const array EMBEDDING_DESTINATIONS = ['object', 'embed'];

    /**
     * @param bool $sameSite whether the other subdomains of the site are trusted as the site itself
     */
    public function __construct(
        private bool $sameSite = true,
    ) {
    }

    /**
     * @param string|null $site        the value of `Sec-Fetch-Site`
     * @param string|null $mode        the value of `Sec-Fetch-Mode`
     * @param string|null $destination the value of `Sec-Fetch-Dest`
     * @param string      $method      the method the request was sent with, never one a parameter overrides
     */
    public function allows(?string $site, ?string $mode, ?string $destination, string $method): bool
    {
        if (null === $site || 'same-origin' === $site || 'none' === $site || ($this->sameSite && 'same-site' === $site)) {
            return true;
        }

        return 'navigate' === $mode
            && \in_array($method, ['GET', 'HEAD'], true)
            && !\in_array($destination, self::EMBEDDING_DESTINATIONS, true);
    }
}
