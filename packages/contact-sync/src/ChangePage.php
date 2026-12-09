<?php

declare(strict_types=1);

namespace Phil\ContactSync;

/**
 * One answer to a synchronization report: the paths changed, each with its new entity tag, the paths removed, and
 * the token to give back next. When `truncated`, the server sent part of the changes only (RFC 6578, `507` on the
 * address book itself): asking again with `token` gives the rest.
 */
final readonly class ChangePage
{
    /**
     * @param array<string, string> $changed the entity tag of each changed path
     * @param list<string>          $removed
     */
    public function __construct(
        public array $changed,
        public array $removed,
        public SyncToken $token,
        public bool $truncated,
    ) {
    }
}
