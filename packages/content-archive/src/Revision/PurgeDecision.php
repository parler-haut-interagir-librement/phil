<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Revision;

/**
 * What a purge does with one revision, and why.
 */
final readonly class PurgeDecision
{
    public function __construct(
        public Revision $revision,
        public PurgeReason $reason,
    ) {
    }
}
