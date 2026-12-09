<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application\Source;

use Phil\Url\Exception\UrlException;
use Phil\Url\Url;
use Uri\WhatWg\Url as WhatWgUrl;

/**
 * An address written in a page, resolved against the page by the WHATWG URL Standard, as a browser resolves it, then
 * read by phil/url: null when it is not a public http or https address, or a `localhost` one when it is allowed.
 */
final readonly class Addresses
{
    private function __construct()
    {
    }

    public static function resolve(string $href, Url $base, bool $allowLocalhost = false): ?Url
    {
        $resolved = WhatWgUrl::parse($href, WhatWgUrl::parse($base->toString()));

        if (!$resolved instanceof WhatWgUrl) {
            return null;
        }

        try {
            return Url::fromString($resolved->toAsciiString(), $allowLocalhost);
        } catch (UrlException) {
            return null;
        }
    }

    /**
     * The address without its fragment: a link to `/post#comments` links to `/post`.
     */
    public static function withoutFragment(Url $url): string
    {
        return explode('#', $url->toString())[0];
    }
}
