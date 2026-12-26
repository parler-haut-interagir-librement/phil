<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Infrastructure\EventListener;

use Phil\Reputation\Event\ReputationChanged;
use Phil\ReputationBundle\Application\Standings;

/**
 * Drops the cached standing of a member whose points moved, before the other listeners read it: those a forgotten voter
 * had recognized, and the changes an application makes with `Reputation` itself.
 */
final readonly class ForgetCachedStanding
{
    public function __construct(
        private Standings $standings,
    ) {
    }

    public function __invoke(ReputationChanged $event): void
    {
        $this->standings->forget($event->change->member);
    }
}
