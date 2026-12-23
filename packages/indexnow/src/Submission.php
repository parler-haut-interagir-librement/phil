<?php

declare(strict_types=1);

namespace Phil\Indexnow;

use Phil\Indexnow\Exception\InvalidIndexNow;
use Phil\Url\Url;

/**
 * One request to an IndexNow endpoint: the addresses of one site, 1 to 10 000 of them, each once, all on the site's
 * host and vouched for by its key.
 */
final readonly class Submission
{
    public const int MAX_URLS = 10_000;

    /** @var non-empty-list<string> */
    public array $urls;

    /**
     * @param array<array-key, Url> $urls
     *
     * @throws InvalidIndexNow when there is no address or more than 10 000, or one is on another host or out of the
     *                         key's folder
     */
    public function __construct(
        public Site $site,
        array $urls,
    ) {
        $written = [];

        foreach ($urls as $url) {
            if ($url->host !== $site->host || !$site->key->covers($url)) {
                throw InvalidIndexNow::because(\sprintf('%s is not an address of %s that its key vouches for.', $url->toString(), $site->host));
            }

            $written[] = $url->toString();
        }

        $written = array_values(array_unique($written));

        if ([] === $written || \count($written) > self::MAX_URLS) {
            throw InvalidIndexNow::because(\sprintf('A submission holds 1 to %d addresses; this one holds %d.', self::MAX_URLS, \count($written)));
        }

        $this->urls = $written;
    }

    /**
     * The body of the request, as the protocol names its fields; `keyLocation` only when the key file is not at the
     * root.
     *
     * @return array{host: string, key: string, keyLocation?: string, urlList: non-empty-list<string>}
     */
    public function toArray(): array
    {
        $body = ['host' => $this->site->host, 'key' => $this->site->key->value];

        if ($this->site->key->location instanceof Url) {
            $body['keyLocation'] = $this->site->key->location->toString();
        }

        $body['urlList'] = $this->urls;

        return $body;
    }
}
