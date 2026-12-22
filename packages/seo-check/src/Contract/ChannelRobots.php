<?php

declare(strict_types=1);

namespace Phil\SeoCheck\Contract;

use Phil\Url\Url;

/**
 * The robots.txt each storefront or channel serves: a crawler kept away from a page by it never reads the page, nor
 * its `noindex`. `Bridge\LinkChecker\RobotsTxtChannels` reads robots.txt files by phil/link-checker.
 */
interface ChannelRobots
{
    /**
     * The rule of the channel's robots.txt that keeps crawlers away from the address, as written,
     * `Disallow: /private/`; null when none does. `$channel` is null for a page served in one channel only.
     */
    public function exclusion(Url $url, ?string $channel): ?string;
}
