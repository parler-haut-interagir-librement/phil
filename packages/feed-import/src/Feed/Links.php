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
    /** The base parsed last: the links of a feed or an entry share it, and each would otherwise parse it again. */
    private static ?string $lastBase = null;

    private static ?WhatWgUrl $lastParsedBase = null;

    private function __construct()
    {
    }

    /**
     * The absolute form of an address, of any scheme, or null when it cannot be read: no base for a relative address,
     * or longer than an address may be. A base longer than an address may be is none: parsing it for each of many
     * short links would make the work grow with the product of their lengths.
     */
    public static function resolve(string $address, ?string $base): ?string
    {
        $address = trim($address);

        if ('' === $address || \strlen($address) > Url::MAX_LENGTH) {
            return null;
        }

        return WhatWgUrl::parse($address, self::parsedBase($base))?->toAsciiString();
    }

    private static function parsedBase(?string $base): ?WhatWgUrl
    {
        if (null === $base || \strlen($base) > Url::MAX_LENGTH) {
            return null;
        }

        if ($base !== self::$lastBase) {
            self::$lastParsedBase = WhatWgUrl::parse($base);
            self::$lastBase = $base;
        }

        return self::$lastParsedBase;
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
