<?php

declare(strict_types=1);

namespace Phil\ScheduledTransitionsBundle\Application;

use DateInterval;
use DateTimeImmutable;
use Phil\Resource\ResourceReference;
use Phil\ScheduledTransitionsBundle\Domain\Exception\InvalidSchedule;
use Phil\ScheduledTransitionsBundle\Domain\Exception\NoHandler;
use Phil\ScheduledTransitionsBundle\Domain\Exception\StaleTransition;
use Phil\ScheduledTransitionsBundle\Domain\Model\ScheduledTransition;
use Phil\ScheduledTransitionsBundle\Domain\Repository\ScheduledTransitionRepository;
use Psr\Clock\ClockInterface;
use Throwable;

/**
 * Transitions planned for a moment: scheduled — or moved, when the same one is already pending —, cancelled, and
 * applied by their handler once due, each failed attempt retried at the next run until the attempts are spent. A
 * transition its handler finds stale — refused by its workflow — is not retried.
 *
 * A batch is applied all at once, in one transaction, or not at all: one transition that fails or is stale undoes the
 * others, and the whole batch is retried, or classed stale, together.
 *
 * A run claims each transition before applying it, for `$claimFor` seconds: two runs at once — a slow cron run and the
 * next, cron and a worker — never apply the same transition twice. The outcome is saved even when the handler's own
 * failed flush has closed the entity manager; the run then stops, and the next one takes the rest.
 */
final readonly class Scheduler
{
    /**
     * @param iterable<TransitionHandler> $handlers
     */
    public function __construct(
        private ScheduledTransitionRepository $transitions,
        private iterable $handlers,
        private ClockInterface $clock,
        private int $maxAttempts = 3,
        private int $claimFor = 600,
    ) {
    }

    /**
     * @throws InvalidSchedule when the same transition is already pending in a batch: the batch is moved instead
     */
    public function schedule(ResourceReference $resource, string $transition, DateTimeImmutable $at): ScheduledTransition
    {
        $pending = $this->pendingTransition($resource, $transition);

        if ($pending instanceof ScheduledTransition) {
            if (null !== $pending->batch()) {
                throw InvalidSchedule::because(\sprintf('The transition "%s" of %s is in the batch "%s": move the batch, or cancel it.', $transition, $resource->toString(), $pending->batch()));
            }

            $pending->reschedule($at);
            $this->transitions->save($pending);

            return $pending;
        }

        $scheduled = ScheduledTransition::of($resource, $transition, $at);
        $this->transitions->save($scheduled);

        return $scheduled;
    }

    /**
     * Schedules transitions together, at the batch's moment: the batch's pending transitions move to it, a transition
     * already pending on its own joins the batch. Without entries, moves the batch.
     *
     * @return list<ScheduledTransition> the batch's pending transitions
     *
     * @throws InvalidSchedule when a transition is pending in another batch; nothing is then changed
     */
    public function scheduleBatch(string $batch, DateTimeImmutable $at, BatchEntry ...$entries): array
    {
        $batch = ScheduledTransition::batchName($batch);
        $joining = [];
        $created = [];

        foreach ($entries as $entry) {
            $pending = $this->pendingTransition($entry->resource, $entry->transition);

            if (!$pending instanceof ScheduledTransition) {
                $created[] = ScheduledTransition::of($entry->resource, $entry->transition, $at, $batch);
            } elseif (null === $pending->batch()) {
                $joining[] = $pending;
            } elseif ($batch !== $pending->batch()) {
                throw InvalidSchedule::because(\sprintf('The transition "%s" of %s is already in the batch "%s".', $entry->transition, $entry->resource->toString(), $pending->batch()));
            }
        }

        // Nothing changes before every entry is checked: a managed transition changed here would be saved by the next flush.
        foreach ($joining as $pending) {
            $pending->joinBatch($batch);
        }

        $members = [...$this->transitions->pendingInBatch($batch), ...$joining, ...$created];

        foreach ($members as $member) {
            $member->reschedule($at);
        }

        $this->transitions->save(...$members);

        return $this->transitions->pendingInBatch($batch);
    }

    /**
     * Cancels a resource's pending transitions, or one of them; returns how many.
     */
    public function cancel(ResourceReference $resource, ?string $transition = null): int
    {
        $cancelled = array_filter($this->transitions->pendingFor($resource), static fn (ScheduledTransition $pending): bool => null === $transition || $pending->transition() === $transition);

        return $this->cancelAll($cancelled);
    }

    /**
     * Cancels a batch's pending transitions; returns how many.
     */
    public function cancelBatch(string $batch): int
    {
        return $this->cancelAll($this->transitions->pendingInBatch($batch));
    }

    /**
     * @return list<ScheduledTransition>
     */
    public function pendingFor(ResourceReference $resource): array
    {
        return $this->transitions->pendingFor($resource);
    }

    /**
     * @return list<ScheduledTransition>
     */
    public function pendingInBatch(string $batch): array
    {
        return $this->transitions->pendingInBatch($batch);
    }

    /**
     * Applies a batch now, by hand, before its moment: all of it, or none of it, as at its moment.
     */
    public function applyBatch(string $batch): RunReport
    {
        $now = $this->clock->now();
        $members = $this->transitions->pendingInBatch($batch);

        // Moved to now first: a run claims only a transition that is due.
        foreach ($members as $member) {
            $member->reschedule($now);
        }

        $this->transitions->save(...$members);

        return $this->applyTogether($members, $now);
    }

    /**
     * Applies the transitions that are due, at most so many; a batch is applied whole, even past the limit.
     */
    public function runDue(int $limit = 100): RunReport
    {
        $now = $this->clock->now();
        $report = new RunReport();

        // The rest of a batch applied with its first transition is no longer pending when its turn comes; a batch undone
        // has closed the store, and the run stops.
        foreach ($this->transitions->due($now, $limit) as $due) {
            $batch = $due->batch();
            $report = $report->plus(null === $batch ? $this->applyAlone($due, $now) : $this->applyTogether($this->transitions->pendingInBatch($batch), $now));

            if (!$this->transitions->isUsable()) {
                break;
            }
        }

        return $report;
    }

    private function applyAlone(ScheduledTransition $due, DateTimeImmutable $now): RunReport
    {
        if (!$this->claim($due)) {
            return new RunReport();
        }

        try {
            $this->handlerFor($due)->apply($due->resource(), $due->transition());
            $due->applied($now);
            $report = new RunReport(applied: 1);
        } catch (StaleTransition $stale) {
            $due->stale($stale->getMessage());
            $report = new RunReport(stale: 1);
        } catch (Throwable $throwable) {
            $due->failed($throwable->getMessage(), $this->maxAttempts);
            $report = new RunReport(failed: 1);
        }

        $this->transitions->record($due);

        return $report;
    }

    /**
     * @param list<ScheduledTransition> $members
     */
    private function applyTogether(array $members, DateTimeImmutable $now): RunReport
    {
        $claimed = [];

        foreach ($members as $member) {
            if (!$this->claim($member)) {
                // Another run holds part of the batch, or part of it was moved: none of it is applied now.
                array_map($this->transitions->record(...), $claimed);

                return new RunReport();
            }

            $claimed[] = $member;
        }

        /** @var array{ScheduledTransition, Throwable}|null $cause */
        $cause = null;

        try {
            $this->transitions->atomically(function () use ($members, $now, &$cause): void {
                foreach ($members as $member) {
                    try {
                        $this->handlerFor($member)->apply($member->resource(), $member->transition());
                    } catch (Throwable $throwable) {
                        $cause = [$member, $throwable];

                        throw $throwable;
                    }
                }

                foreach ($members as $member) {
                    $member->applied($now);
                    $this->transitions->record($member);
                }
            });
        } catch (Throwable $throwable) {
            // Only a handler's failure undoes the batch; one of the store's own goes on up, the claims lapsing.
            if (null === $cause) {
                throw $throwable;
            }

            return $this->undone($members, ...$cause);
        }

        return new RunReport(applied: \count($members));
    }

    /**
     * @param list<ScheduledTransition> $members
     */
    private function undone(array $members, ScheduledTransition $culprit, Throwable $cause): RunReport
    {
        $stale = $cause instanceof StaleTransition;

        foreach ($members as $member) {
            $reason = $member === $culprit ? $cause->getMessage() : \sprintf('The batch was undone by "%s" of %s: %s', $culprit->transition(), $culprit->resource()->toString(), $cause->getMessage());

            if ($stale) {
                $member->stale($reason);
            } else {
                $member->failed($reason, $this->maxAttempts);
            }

            $this->transitions->record($member);
        }

        return $stale ? new RunReport(stale: \count($members)) : new RunReport(failed: \count($members));
    }

    private function claim(ScheduledTransition $due): bool
    {
        // The claim runs from the moment it is made, not from the start of a run that may have lasted.
        $claimedAt = $this->clock->now();

        return $this->transitions->claim($due, $claimedAt, $claimedAt->add(new DateInterval(\sprintf('PT%dS', $this->claimFor))));
    }

    private function pendingTransition(ResourceReference $resource, string $transition): ?ScheduledTransition
    {
        foreach ($this->transitions->pendingFor($resource) as $pending) {
            if ($pending->transition() === $transition) {
                return $pending;
            }
        }

        return null;
    }

    /**
     * @param array<ScheduledTransition> $pending
     */
    private function cancelAll(array $pending): int
    {
        foreach ($pending as $transition) {
            $transition->cancel();
        }

        $this->transitions->save(...$pending);

        return \count($pending);
    }

    private function handlerFor(ScheduledTransition $due): TransitionHandler
    {
        foreach ($this->handlers as $handler) {
            if ($handler->supports($due->resource(), $due->transition())) {
                return $handler;
            }
        }

        throw NoHandler::for($due->resource()->toString(), $due->transition());
    }
}
