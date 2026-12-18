<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Application\Event;

use Phil\ModerationBundle\Domain\ValueObject\Deferral;

/**
 * A moderator set the reports of a target aside until a date.
 */
final readonly class ReportsDeferred
{
    public function __construct(
        public Deferral $deferral,
    ) {
    }
}
