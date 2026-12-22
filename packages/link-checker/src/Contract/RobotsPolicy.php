<?php

declare(strict_types=1);

namespace Phil\LinkChecker\Contract;

use Phil\Url\Url;

/**
 * The robots.txt of the hosts the links name: a link its host keeps crawlers away from is not requested, and the
 * report says which rule kept it away. `Robots\RobotsTxtPolicy` reads robots.txt files the application fetched.
 */
interface RobotsPolicy
{
    /**
     * The rule of the host's robots.txt that keeps the checker away from this address, as written,
     * `Disallow: /private/`; null when none does.
     */
    public function exclusion(Url $url): ?string;
}
