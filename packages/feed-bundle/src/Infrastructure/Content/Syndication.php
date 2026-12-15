<?php

declare(strict_types=1);

namespace Phil\FeedBundle\Infrastructure\Content;

/**
 * What a public content feed shows of a content.
 */
enum Syndication
{
    /** Left out of the feed. */
    case Excluded;

    /** Its title, summary, address and date: what the page's metadata already shows anyone. */
    case Summary;

    /** Its HTML body too, which the feed then shows to anyone, whatever the page asks of its readers. */
    case Full;
}
