<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\Http;

use Override;
use Phil\PodcastBundle\Application\Contract\CrawlerDetector;

/**
 * The robots that say so in their user agent, and requests without one. Short by design: the HTTP libraries podcast
 * applications are built on, such as okhttp, are not in it.
 */
final readonly class UserAgentCrawlers implements CrawlerDetector
{
    private const string PATTERN = '/bot\b|crawl|spider|slurp|scrape|monitor|headless|lighthouse|facebookexternalhit|curl\/|wget\/|python-|go-http-client/i';

    #[Override]
    public function isCrawler(string $userAgent): bool
    {
        return '' === trim($userAgent) || 1 === preg_match(self::PATTERN, $userAgent);
    }
}
