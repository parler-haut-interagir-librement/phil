<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Scheduling;

use DateTimeImmutable;
use Override;
use Phil\ContentBundle\Application\Contract\PublicationSchedule;
use Phil\ContentBundle\Application\Publication\ApprovedDrafts;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Application\Publication\ScheduledPublication;
use Phil\ContentBundle\Domain\Exception\InvalidContent;
use Phil\ScheduledTransitionsBundle\Application\Scheduler;
use Phil\ScheduledTransitionsBundle\Domain\Model\ScheduledTransition;

/**
 * The schedule of publications on `phil/scheduled-transitions-bundle`'s `Scheduler`, each publication named by
 * `PublicationReferences`; `PublicationSubjects` hands it back to the bundle's workflow handler when it is due, with the
 * draft that was approved by scheduling it.
 */
final readonly class ScheduledTransitionsPublicationSchedule implements PublicationSchedule
{
    public function __construct(
        private Scheduler $scheduler,
        private PublicationReferences $references,
        private ApprovedDrafts $approved,
    ) {
    }

    #[Override]
    public function schedule(Publication $publication, string $transition, DateTimeImmutable $at): void
    {
        if (ScheduledPublication::PUBLISH !== $transition && ScheduledPublication::UNPUBLISH !== $transition) {
            throw InvalidContent::because(\sprintf('A publication is scheduled to "publish" or to "unpublish", not to "%s".', mb_substr($transition, 0, 64)));
        }

        $schedule = fn (): string => $this->scheduler->schedule($this->references->referenceOf($publication), $transition, $at)->id;

        if (ScheduledPublication::PUBLISH === $transition) {
            $this->approved->approve($publication, $schedule);
        } else {
            $schedule();
        }
    }

    #[Override]
    public function cancel(Publication $publication, ?string $transition = null): int
    {
        $cancelled = $this->scheduler->cancel($this->references->referenceOf($publication), $transition);

        if (ScheduledPublication::UNPUBLISH !== $transition) {
            $this->approved->forget($publication);
        }

        return $cancelled;
    }

    #[Override]
    public function pending(Publication $publication): array
    {
        return array_map(
            fn (ScheduledTransition $pending): ScheduledPublication => new ScheduledPublication(
                $pending->transition(),
                $pending->dueAt(),
                ScheduledPublication::PUBLISH === $pending->transition() && !$this->approved->holds($this->approved->approvedFor($publication, $pending->id)),
            ),
            $this->scheduler->pendingFor($this->references->referenceOf($publication)),
        );
    }
}
