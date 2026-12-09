<?php

declare(strict_types=1);

namespace Phil\FeedImport\Feed;

use Phil\Url\Exception\UrlException;
use Phil\Url\Url;
use Uri\WhatWg\Url as WhatWgUrl;

/**
 * Relative addresses resolved as a browser resolves them, by the WHATWG URL Standard, against the base an element
 * gives — its `xml:base`, or the address the feed was read from.
 *
 * @internal
 */
final class Links
{
    private function __construct()
    {
    }

    /**
     * The absolute form of an address, of any scheme, or null when it cannot be read: no base for a relative address,
     * or longer than an address may be.
     */
    public static function resolve(string $address, ?string $base): ?string
    {
        $address = trim($address);

        if ('' === $address || \strlen($address) > Url::MAX_LENGTH) {
            return null;
        }

        $parsedBase = null === $base ? null : WhatWgUrl::parse($base);

        return WhatWgUrl::parse($address, $parsedBase)?->toAsciiString();
    }

    /**
     * The address, resolved, when it is a public web address as `phil/url` reads it; null otherwise.
     */
    public static function web(?string $address, ?string $base): ?Url
    {
        $resolved = null === $address ? null : self::resolve($address, $base);

        if (null === $resolved) {
            return null;
        }

        try {
            return Url::fromString($resolved);
        } catch (UrlException) {
            return null;
        }
    }
}
