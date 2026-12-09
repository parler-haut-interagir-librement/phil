<?php

declare(strict_types=1);

namespace Phil\ContactSync;

/**
 * The card changed on the server since the version the application sent from (`412`): nothing was written. Both
 * versions are kept for review — `ours`, the vCard the application sent, and `theirs`, the server's version, or null
 * when the server no longer has the card, or already had one at a path the application thought new.
 */
final readonly class Conflict implements SaveOutcome
{
    public function __construct(
        public string $href,
        public string $ours,
        public ?RemoteCard $theirs,
    ) {
    }
}
