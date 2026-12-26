<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\Http;

use Symfony\Component\HttpFoundation\Response;

/**
 * The headers of a feed and of the files of an episode.
 *
 * @internal
 */
final class FileHeaders
{
    /**
     * @param bool $private whether it goes to one listener: no cache but theirs, no search engine
     * @param bool $byToken whether the address alone opens it, and no cookie
     * @param int  $maxAge  how long the caches keep what is public, in seconds; 0 to ask again each time
     */
    public static function apply(Response $response, bool $private, bool $byToken, int $maxAge): void
    {
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        if ($private) {
            $response->setPrivate();
            $response->headers->addCacheControlDirective('no-cache');
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $response->headers->set('Referrer-Policy', 'no-referrer');
        } elseif ($maxAge > 0) {
            $response->setPublic();
            $response->setMaxAge($maxAge);
        } else {
            $response->setPrivate();
            $response->headers->addCacheControlDirective('no-cache');
        }

        // Players on the web read the feed, the chapters and the transcripts from their own origin. No credentials go
        // with a wildcard, so what a cookie opens stays closed to them.
        if (!$private || $byToken) {
            $response->headers->set('Access-Control-Allow-Origin', '*');
        }
    }
}
