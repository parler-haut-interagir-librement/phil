<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application\Contract;

/**
 * Whether a user agent declares itself a robot, whose downloads are not counted.
 */
interface CrawlerDetector
{
    public function isCrawler(string $userAgent): bool;
}
