<?php

declare(strict_types=1);

namespace Phil\ShareLinks;

/**
 * The headers of every page a link opens: kept out of search engines and shared caches, and no `Referer` sent to the
 * links it holds, which would carry the token along.
 */
final class ResponseHeaders
{
    public const array HEADERS = [
        'Cache-Control' => 'private, no-store',
        'Referrer-Policy' => 'no-referrer',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    private function __construct()
    {
    }
}
