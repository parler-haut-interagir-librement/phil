<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Scheduling;

use DateTimeImmutable;
use Override;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Infrastructure\Scheduling\PublicationReferences;
use Phil\ContentExpiry\Contract\ExpirySchedule;
use Phil\ContentExpiry\Exception\ActionRefused;
use Phil\ScheduledTransitionsBundle\Application\Scheduler;
use Phil\ScheduledTransitionsBundle\Domain\Exception\InvalidSchedule;
use Phil\ScheduledTransitionsBundle\Domain\Model\ScheduledTransition;

/**
 * Plans on phil/scheduled-transitions-bundle, under the names phil/content-bundle gives its publications: the end of an
 * embargo is the very `publish` its administration shows.
 */
final readonly class SchedulerExpirySchedule implements ExpirySchedule
{
    public function __construct(
        private Scheduler $scheduler,
        private PublicationReferences $references,
    ) {
    }

    #[Override]
    public function plan(Publication $publication, string $transition, DateTimeImmutable $at): void
    {
        try {
            $this->scheduler->schedule($this->references->referenceOf($publication), $transition, $at);
        } catch (InvalidSchedule $invalidSchedule) {
            // Planned in a batch, which moves whole.
            throw ActionRefused::because($invalidSchedule->getMessage());
        }
    }

    #[Override]
    public function isPlanned(Publication $publication, string $transition): bool
    {
        return array_any($this->scheduler->pendingFor($this->references->referenceOf($publication)), static fn (ScheduledTransition $pending): bool => $transition === $pending->transition());
    }

    #[Override]
    public function cancel(Publication $publication, ?string $transition = null): void
    {
        $this->scheduler->cancel($this->references->referenceOf($publication), $transition);
    }
}
