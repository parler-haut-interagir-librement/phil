<?php

declare(strict_types=1);

namespace Phil\Reputation\Event;

use Phil\Reputation\ReputationChange;

/**
 * Dispatched after a member's points changed and the ledger was saved: the moment to evaluate their trust level again.
 */
final readonly class ReputationChanged
{
    public function __construct(
        public ReputationChange $change,
    ) {
    }
}
