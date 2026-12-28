<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application;

use InvalidArgumentException;
use Phil\ActivitypubBundle\Domain\Exception\InstanceRefused;
use Uri\WhatWg\Url;

/**
 * The servers the site federates with: every one but those it blocks or, when it names some, only those it allows. A
 * domain covers its subdomains.
 */
final readonly class InstancePolicy
{
    /** @var list<string> */
    private array $blocked;

    /** @var list<string> */
    private array $allowed;

    /**
     * @param list<string> $blocked
     * @param list<string> $allowed none allows every server not blocked
     *
     * @throws InvalidArgumentException when one is not a domain, which would block or allow nothing without a word
     */
    public function __construct(array $blocked = [], array $allowed = [])
    {
        $this->blocked = array_map(self::domain(...), $blocked);
        $this->allowed = array_map(self::domain(...), $allowed);
    }

    /**
     * The domain as the addresses of its servers write it: `spämmer.example.` as `xn--spmmer-cua.example`.
     *
     * @throws InvalidArgumentException when the text is not a domain: an address, a port or a wildcard
     */
    public static function domain(string $domain): string
    {
        $host = 1 === preg_match('{[\s/\\\\:@?#%]}', $domain) ? null : Url::parse('https://'.$domain)?->getAsciiHost();
        $host = null === $host ? '' : preg_replace('/\.$/D', '', $host);

        if (1 !== preg_match('/^[a-z0-9_-]+(?:\.[a-z0-9_-]+)*$/', (string) $host)) {
            throw new InvalidArgumentException(\sprintf('"%s" is not a domain, such as "spam.example".', $domain));
        }

        return (string) $host;
    }

    /**
     * @param string $host a host, with or without its port
     */
    public function allows(string $host): bool
    {
        // `spam.example.`, with the dot of the root, reaches the same server.
        $host = rtrim(strtolower(explode(':', $host)[0]), '.');

        return !$this->covers($this->blocked, $host) && ([] === $this->allowed || $this->covers($this->allowed, $host));
    }

    /**
     * @throws InstanceRefused when the server is not federated with
     */
    public function check(string $host): void
    {
        if (!$this->allows($host)) {
            throw InstanceRefused::host($host);
        }
    }

    /**
     * @param list<string> $domains
     */
    private function covers(array $domains, string $host): bool
    {
        return array_any($domains, static fn (string $domain): bool => $host === $domain || str_ends_with($host, '.'.$domain));
    }
}
