<?php

declare(strict_types=1);

namespace Phil\TrustLevels\Event;

use Phil\TrustLevels\TrustChange;

/**
 * Dispatched after a member's level changed and was saved.
 */
final readonly class TrustLevelChanged
{
    public function __construct(
        public TrustChange $change,
    ) {
    }
}
