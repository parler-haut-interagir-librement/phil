<?php

declare(strict_types=1);

namespace Phil\FeedBundle\Infrastructure\Content;

use Override;
use Phil\ContentBundle\Application\Publication\PublishedContent;
use Phil\FeedBundle\Infrastructure\Content\Contract\SyndicationPolicy;

/**
 * The same decision for every content of a feed: `syndication: summary` or `syndication: full`.
 */
final readonly class FixedSyndication implements SyndicationPolicy
{
    public function __construct(
        private Syndication $syndication,
    ) {
    }

    #[Override]
    public function syndication(PublishedContent $content): Syndication
    {
        return $this->syndication;
    }
}
