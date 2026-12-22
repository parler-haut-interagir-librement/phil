<?php

declare(strict_types=1);

namespace Phil\LinkChecker\Robots;

use Override;
use Phil\LinkChecker\Contract\RobotsPolicy;
use Phil\LinkChecker\Exception\InvalidOption;
use Phil\Url\Url;

/**
 * The robots.txt files the application fetched, by host: a host without one excludes nothing, as a robots.txt that
 * answers 404 does. The checker fetches none itself: when and how often to read them is the application's choice.
 */
final readonly class RobotsTxtPolicy implements RobotsPolicy
{
    /** The product token of the checker's `User-Agent`, `PhilLinkChecker/0.1`. */
    public const string AGENT = 'PhilLinkChecker';

    /** @var array<string, RobotsRules> */
    private array $hosts;

    /**
     * @param array<array-key, string> $robotsTxt the content of each host's robots.txt, by host in lowercase ASCII
     */
    public function __construct(array $robotsTxt, string $agent = self::AGENT)
    {
        $hosts = [];

        foreach ($robotsTxt as $host => $content) {
            if (1 !== preg_match('/^[a-z0-9.-]+$/D', (string) $host)) {
                throw InvalidOption::host((string) $host);
            }

            $hosts[(string) $host] = RobotsRules::parse($content, $agent);
        }

        $this->hosts = $hosts;
    }

    #[Override]
    public function exclusion(Url $url): ?string
    {
        return ($this->hosts[$url->host] ?? null)?->exclusion($url);
    }
}
