<?php

declare(strict_types=1);

namespace Phil\UserBlocks\Event;

use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\TargetKind;

/**
 * Dispatched after a member took or changed a measure, with identifiers only: the moment to drop a follow between two
 * members once one blocks the other, or to clear a cached feed. Never show it to the target.
 */
final readonly class RestrictionAdded
{
    public function __construct(
        public string $owner,
        public TargetKind $kind,
        public string $target,
        public RestrictionLevel $level,
    ) {
    }
}
