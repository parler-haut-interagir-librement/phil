<?php

declare(strict_types=1);

namespace Phil\ContactSync;

/**
 * What changed in an address book since a token: the cards changed or added, read whole, and the paths removed. The
 * application applies both, then stores `token`. When not `complete`, the server still had pages to send after the
 * client's limit: pulling again from `token` gives the rest.
 */
final readonly class Pull
{
    /**
     * @param list<RemoteCard> $cards
     * @param list<string>     $removed
     */
    public function __construct(
        public array $cards,
        public array $removed,
        public SyncToken $token,
        public bool $complete,
    ) {
    }
}
