<?php

declare(strict_types=1);

namespace Phil\SeoCheck\Bridge\LinkChecker;

use Override;
use Phil\LinkChecker\Robots\RobotsRules;
use Phil\SeoCheck\Contract\ChannelRobots;
use Phil\Url\Url;

/**
 * The robots.txt of each storefront or channel, read by the `RobotsRules` of phil/link-checker as RFC 9309 reads
 * them, for the crawler named — the groups of `*` by default. A channel without one keeps no crawler away.
 */
final readonly class RobotsTxtChannels implements ChannelRobots
{
    /** The key of the robots.txt of a page served in one channel only. */
    public const string DEFAULT_CHANNEL = '';

    /** @var array<string, RobotsRules> */
    private array $channels;

    /**
     * @param array<string, string> $robotsTxt the content of each channel's robots.txt, by channel
     */
    public function __construct(array $robotsTxt, string $agent = '*')
    {
        $this->channels = array_map(static fn (string $content): RobotsRules => RobotsRules::parse($content, $agent), $robotsTxt);
    }

    #[Override]
    public function exclusion(Url $url, ?string $channel): ?string
    {
        return ($this->channels[$channel ?? self::DEFAULT_CHANNEL] ?? null)?->exclusion($url);
    }
}
