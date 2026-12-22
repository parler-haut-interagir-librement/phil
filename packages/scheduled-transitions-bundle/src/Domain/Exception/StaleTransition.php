<?php

declare(strict_types=1);

namespace Phil\ScheduledTransitionsBundle\Domain\Exception;

use RuntimeException;

/**
 * A transition that no longer applies — its workflow refuses it, the page being already published —: another attempt
 * would be refused the same way, so the transition is classed stale instead of retried.
 */
final class StaleTransition extends RuntimeException implements SchedulerException
{
    public static function refused(string $resource, string $transition, string $workflow): self
    {
        return new self(\sprintf('The workflow "%s" no longer allows "%s" on %s.', $workflow, $transition, $resource));
    }
}
