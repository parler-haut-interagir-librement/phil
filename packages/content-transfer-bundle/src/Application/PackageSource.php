<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Application;

use SensitiveParameter;

/**
 * A site the target site pulls packages from: the address of its export, the identifier its packages must carry, and
 * the token it expects.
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
     * The address of the export of these roots, to this depth.
     *
     * @param list<string> $roots the keys of the items, `kind:id`
     */
    public function exportUrl(array $roots, int $depth): string
    {
        $query = http_build_query(['root' => $roots, 'depth' => $depth], '', '&', \PHP_QUERY_RFC3986);

        return $this->url.(str_contains($this->url, '?') ? '&' : '?').$query;
    }
}
