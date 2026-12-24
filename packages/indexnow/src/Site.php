<?php

declare(strict_types=1);

namespace Phil\Indexnow;

use Phil\Indexnow\Exception\InvalidIndexNow;
use Phil\Url\Url;

/**
 * A host the application submits addresses of, and the key that proves it owns them. Each host has its own key: a site
 * served on two hosts is two sites, and their addresses are submitted apart.
 */
final readonly class Site
{
    public string $host;

    /**
     * @throws InvalidIndexNow when the host is not a lowercase host name, or the key file lives on another host
     */
    public function __construct(
        string $host,
        public Key $key,
    ) {
        if (\strlen($host) > 253 || 1 !== preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/D', $host)) {
            throw InvalidIndexNow::because(\sprintf('A site is a host name in lowercase, as "example.org"; "%s" is not.', mb_substr($host, 0, 80)));
        }

        if ($key->location instanceof Url && $key->location->host !== $host) {
            throw InvalidIndexNow::because(\sprintf('The key file of %s lives on that host, not on %s.', $host, $key->location->host));
        }

        $this->host = $host;
    }
}
