<?php

declare(strict_types=1);

namespace Phil\SeoCheck\Rule;

use Override;
use Phil\SeoCheck\CheckedPage;
use Phil\SeoCheck\Contract\ChannelRobots;
use Phil\SeoCheck\Contract\SeoRule;
use Phil\SeoCheck\Finding;
use Phil\SeoCheck\Message;
use Phil\SeoCheck\Severity;

/**
 * Each rendering is reachable by crawlers as the robots.txt of its storefront or channel says: an indexable page that
 * a rule keeps crawlers away from is never read again; a page that is not indexable but kept away cannot have its
 * `noindex` read, and may stay indexed by the links that name it, as Google warns. A rendering that answers with a
 * redirect or an error is left to `http-status`.
 */
final readonly class RobotsTxt implements SeoRule
{
    public const string NAME = 'robots-txt';

    public function __construct(
        private ChannelRobots $robots,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return self::NAME;
    }

    #[Override]
    public function check(CheckedPage $page): iterable
    {
        foreach ($page->renderings as $rendering) {
            $status = $rendering->page->status;
            $channel = $rendering->page->channel;
            $exclusion = $status >= 200 && $status < 300 ? $this->robots->exclusion($rendering->page->url, $channel) : null;

            if (null === $exclusion) {
                continue;
            }

            $path = Excerpt::path($rendering->page->url);
            $parameters = ['path' => $path, 'rule' => Excerpt::of($exclusion)];

            yield match (true) {
                !$page->isIndexableIn($channel) => new Finding(self::NAME, Severity::Warning, new Message('robots-txt.hides-noindex', $parameters), $path),
                null !== $channel => new Finding(self::NAME, Severity::Error, new Message('robots-txt.blocked-in-channel', [...$parameters, 'channel' => $channel]), $path),
                default => new Finding(self::NAME, Severity::Error, new Message('robots-txt.blocked', $parameters), $path),
            };
        }
    }
}
