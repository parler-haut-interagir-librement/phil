<?php

declare(strict_types=1);

namespace Phil\FeedImport\Feed;

/**
 * The syntax a feed is written in.
 */
enum FeedFormat: string
{
    /** RSS 2.0, and the RSS 0.91 and 0.92 it extends: an `rss` root without a namespace, its items in its `channel`. */
    case Rss2 = 'rss2';
    /** RSS 1.0, and RSS 0.90 before it: an RDF document, its items beside its `channel`. */
    case Rss1 = 'rss1';
    /** Atom 1.0, RFC 4287. */
    case Atom = 'atom';
}
