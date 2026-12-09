<?php

declare(strict_types=1);

namespace Phil\FeedImport\Feed;

use Phil\Url\Url;

/**
 * A feed read: its syntax, its title, the site it belongs to, the address it gives for itself and the WebSub hubs it
 * announces, how long it asks to be cached, its entries in the order of the feed, the entries left out, and whether
 * entries past the bound were left unread.
 */
final readonly class Feed
{
    /**
     * @param list<Url>           $hubs
     * @param list<FeedEntry>     $entries
     * @param list<RejectedEntry> $rejected
     * @param ?int                $ttl      the seconds the feed asks to be cached, from its RSS `ttl` in minutes
     */
    public function __construct(
        public FeedFormat $format,
        public ?string $title = null,
        public ?Url $link = null,
        public ?Url $self = null,
        public array $hubs = [],
        public ?int $ttl = null,
        public array $entries = [],
        public array $rejected = [],
        public bool $truncated = false,
    ) {
    }
}
