<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Application;

use Phil\Url\Exception\UrlException;
use Phil\Url\Url;
use SensitiveParameter;

/**
 * A site the target site pulls packages from: the address of its export, the identifier its packages must carry, and
 * the token it expects.
 *
 * The token is reusable and opens the source's export: it travels over HTTPS only, or over HTTP to `localhost` and
 * the names under `.localhost` of a source allowed on localhost, the loopback names of RFC 6761 that never cross a
 * network.
 */
final readonly class PackageSource
{
    /**
     * @param string $origin         the identifier of the site, which every package pulled from it must carry
     * @param bool   $allowLocalhost whether its packages may have base addresses on localhost, for development
     */
    public function __construct(
        public string $name,
        public string $url,
        public string $origin,
        #[SensitiveParameter]
        public string $token,
        public bool $allowLocalhost,
    ) {
    }

    /**
     * Whether the token may be sent to this address: an absolute address without a fragment, on HTTPS, or on HTTP to a
     * loopback name when the source is allowed on localhost.
     */
    public static function carriesTokenSafely(mixed $url, bool $allowLocalhost): bool
    {
        try {
            $address = \is_string($url) ? Url::fromString($url, $allowLocalhost) : null;
        } catch (UrlException) {
            return false;
        }

        return $address instanceof Url && null === $address->fragment && ('https' === $address->scheme || self::isLoopback($address->host));
    }

    /**
     * The address of the export of these roots, to this depth.
     *
     * @param list<string> $roots the keys of the items, `kind:id`
     */
    public function exportUrl(array $roots, int $depth): string
    {
        $query = http_build_query(['root' => $roots, 'depth' => $depth], '', '&', \PHP_QUERY_RFC3986);

        return $this->url.(str_contains($this->url, '?') ? '&' : '?').$query;
    }

    /**
     * `Url` accepts these names only when localhost is allowed.
     */
    private static function isLoopback(string $host): bool
    {
        return 'localhost' === $host || str_ends_with($host, '.localhost');
    }
}
