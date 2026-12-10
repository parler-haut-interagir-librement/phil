<?php

declare(strict_types=1);

namespace Phil\SearchConsole;

use Override;
use Phil\SearchConsole\Exception\InvalidQuery;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;
use Stringable;

/**
 * A Search Console property, as Google names it: a domain property, `sc-domain:example.com`, which covers every scheme
 * and every subdomain, or a URL-prefix property, `https://example.com/blog/`, which covers the addresses under it.
 *
 * The domain is read by phil/url, in ASCII and in lowercase; the prefix too, and it holds no query nor fragment and ends
 * with a slash, as Google writes it. Any site may be one: the package keeps no list of its own.
 */
final readonly class Property implements Stringable
{
    private const string DOMAIN = 'sc-domain:';

    private function __construct(
        public string $siteUrl,
        private Url $url,
        private bool $domain,
    ) {
    }

    /**
     * @throws InvalidQuery when the text is neither a domain property nor a URL prefix
     */
    public static function of(string $siteUrl): self
    {
        if (str_starts_with($siteUrl, self::DOMAIN)) {
            return self::domain(substr($siteUrl, \strlen(self::DOMAIN)));
        }

        try {
            $url = Url::fromString($siteUrl);
        } catch (InvalidUrl $invalidUrl) {
            throw new InvalidQuery(\sprintf('A property is "sc-domain:" and a domain, or an address prefix such as "https://example.com/": %s', $invalidUrl->getMessage()), 0, $invalidUrl);
        }

        if (null !== $url->query || null !== $url->fragment || !str_ends_with($url->path, '/')) {
            throw new InvalidQuery('An address prefix property has no query nor fragment, and its path ends with "/".');
        }

        return new self($url->toString(), $url, false);
    }

    /**
     * The domain property of a host: `example.com` gives `sc-domain:example.com`.
     *
     * @throws InvalidQuery when the text is not a host name
     */
    public static function domain(string $host): self
    {
        try {
            $url = Url::fromString('https://'.$host);
        } catch (InvalidUrl $invalidUrl) {
            throw new InvalidQuery(\sprintf('A domain property names a host, such as "sc-domain:example.com": %s', $invalidUrl->getMessage()), 0, $invalidUrl);
        }

        if ('https://'.$url->host.'/' !== $url->toString()) {
            throw new InvalidQuery('A domain property names a host only, without a port nor a path.');
        }

        return new self(self::DOMAIN.$url->host, $url, true);
    }

    public function isDomain(): bool
    {
        return $this->domain;
    }

    /**
     * The host of the property: the domain, or the host of the prefix.
     */
    public function host(): string
    {
        return $this->url->host;
    }

    /**
     * Whether an address is one of the property's: under its domain, any scheme, or under its prefix.
     */
    public function covers(Url $address): bool
    {
        if ($this->domain) {
            return $address->isOn($this->url->host);
        }

        return $address->scheme === $this->url->scheme
            && $address->host === $this->url->host
            && $address->port === $this->url->port
            && str_starts_with($address->path, $this->url->path);
    }

    public function equals(self $other): bool
    {
        return $this->siteUrl === $other->siteUrl;
    }

    public function toString(): string
    {
        return $this->siteUrl;
    }

    #[Override]
    public function __toString(): string
    {
        return $this->siteUrl;
    }
}
