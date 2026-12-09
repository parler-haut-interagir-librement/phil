<?php

declare(strict_types=1);

namespace Phil\ContentTransfer;

use Phil\ContentTransfer\Exception\InvalidTransfer;
use Phil\Url\Exception\UrlException;
use Phil\Url\Url;

/**
 * The source site: its identifier, which keys what the target site remembers of it, and its base addresses, one to
 * eight, `https://site.example` and `https://media.site.example/uploads`: an address under one of them belongs to the
 * source site, and the links to it are rewritten or reported.
 *
 * A base address is read by phil/url, as a browser reads it, then kept without query, fragment or trailing slash; one
 * with a query or a fragment is refused. `localhost` and the names under `.localhost` are refused unless the
 * application allows them, in development and in its tests.
 */
final readonly class Origin
{
    public const int MAX_BASES = 8;

    /**
     * @var non-empty-list<string> the base addresses, the longest first
     */
    public array $bases;

    /**
     * @param list<string> $bases
     */
    public function __construct(
        public string $id,
        array $bases,
        public bool $allowLocalhost = false,
    ) {
        Identifier::site($id);

        $normal = [];

        foreach ($bases as $base) {
            $url = $this->read($base);

            if (!$url instanceof Url || null !== $url->query || null !== $url->fragment) {
                throw InvalidTransfer::because('A base address is an absolute http or https address, without a query or a fragment.');
            }

            $key = $this->normal($url);
            $normal[$key] = $key;
        }

        if ([] === $normal || \count($normal) > self::MAX_BASES) {
            throw InvalidTransfer::because(\sprintf('A site has 1 to %d base addresses.', self::MAX_BASES));
        }

        usort($normal, static fn (string $a, string $b): int => \strlen($b) <=> \strlen($a));
        $this->bases = $normal;
    }

    /**
     * The key of an address of the source site — scheme, host, port and path, without query, fragment or trailing
     * slash —, or null when it is not one: not an address, or under none of the base addresses.
     */
    public function keyOf(string $address): ?string
    {
        $url = $this->read($address);

        if (!$url instanceof Url) {
            return null;
        }

        $key = $this->normal($url);

        foreach ($this->bases as $base) {
            if ($key === $base || str_starts_with($key, $base.'/')) {
                return $key;
            }
        }

        return null;
    }

    private function read(string $address): ?Url
    {
        try {
            return Url::fromString($address, $this->allowLocalhost);
        } catch (UrlException) {
            return null;
        }
    }

    private function normal(Url $url): string
    {
        return $url->scheme.'://'.$url->host.(null === $url->port ? '' : ':'.$url->port).rtrim($url->path, '/');
    }
}
