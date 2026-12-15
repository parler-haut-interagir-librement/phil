<?php

declare(strict_types=1);

namespace Phil\FeedBundle\Infrastructure\Content\Contract;

use Phil\ContentBundle\Application\Publication\PublishedContent;
use Phil\FeedBundle\Infrastructure\Content\Syndication;

/**
 * The application's decision on what a public content feed shows of each content: a feed is read by anyone and kept by
 * shared caches, so a content whose page restricts its readers must not be `Full`.
 */
interface SyndicationPolicy
{
    public function syndication(PublishedContent $content): Syndication;
}
