<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\ValueObject;

use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Uri\WhatWg\Url;

/**
 * An https address of the Fediverse: an actor, an inbox, a key or an object. Plain http is refused, as Mastodon and
 * Lemmy refuse it, because a signature over http proves nothing about who answers. The one exception reads
 * `http://localhost`, on any port, for two sites on a developer's machine: a request to it leaves only in debug.
 */
final readonly class Address
{
    public const int MAX_LENGTH = 2048;

    private const string LOCALHOST = 'localhost';

    /**
     * @param string $target the path and query, as a request to the address names them
     */
    private function __construct(
        public string $value,
        public string $host,
        public string $target,
    ) {
    }

    /**
     * @param string $property the property that held the value, named in the exception
     *
     * @throws InvalidDocument when the value is not an absolute https address, or is longer than MAX_LENGTH
     */
    public static function of(string $value, string $property = 'id'): self
    {
        $url = \strlen($value) > self::MAX_LENGTH ? null : Url::parse($value);

        if (!$url instanceof Url || 'https' !== $url->getScheme() && ('http' !== $url->getScheme() || self::LOCALHOST !== $url->getAsciiHost())) {
            throw InvalidDocument::notAnAddress($property, $value);
        }

        $host = $url->getAsciiHost() ?? throw InvalidDocument::notAnAddress($property, $value);

        $port = $url->getPort();

        $query = $url->getQuery();

        return new self($url->toAsciiString(), null === $port ? $host : $host.':'.$port, $url->getPath().(null === $query ? '' : '?'.$query));
    }

    /**
     * The address of the document that holds a fragment, such as the actor of `https://host/actor#main-key`.
     */
    public function document(): string
    {
        $hash = strpos($this->value, '#');

        return false === $hash ? $this->value : substr($this->value, 0, $hash);
    }

    /**
     * The scheme and the authority, as `https://example.com`.
     */
    public function origin(): string
    {
        return self::originOf($this->host);
    }

    /**
     * The origin of a host the site is reached by: https, but for localhost. Behind a proxy that ends TLS, the request
     * itself may say http.
     */
    public static function originOf(string $host): string
    {
        return (self::LOCALHOST === explode(':', $host)[0] ? 'http://' : 'https://').$host;
    }

    public function isLocalhost(): bool
    {
        return self::LOCALHOST === explode(':', $this->host)[0];
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
