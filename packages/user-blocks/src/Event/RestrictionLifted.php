<?php

declare(strict_types=1);

namespace Phil\UserBlocks\Event;

use Phil\UserBlocks\TargetKind;

/**
 * Dispatched after a member lifted a measure, with identifiers only. A measure that simply expires dispatches nothing.
 */
final readonly class RestrictionLifted
{
    public function __construct(
        public string $owner,
        public TargetKind $kind,
        public string $target,
    ) {
    }
}
