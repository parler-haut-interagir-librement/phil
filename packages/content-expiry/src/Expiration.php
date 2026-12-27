<?php

declare(strict_types=1);

namespace Phil\ContentExpiry;

use DateTimeImmutable;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Action\ExpiryActions;
use Phil\ContentExpiry\Contract\ContentInspector;
use Phil\ContentExpiry\Contract\ExpirySchedule;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Event\ContentExpired;
use Phil\ContentExpiry\Event\ExpiryClosed;
use Phil\ContentExpiry\Exception\ActionRefused;
use Phil\ContentExpiry\Exception\ContentChanged;
use Phil\ContentExpiry\Exception\ContentGone;
use Phil\ContentExpiry\Exception\InvalidExpiry;
use Phil\ContentExpiry\Exception\NothingToExpire;
use Phil\ContentExpiry\Internal\Instant;
use Phil\ContentExpiry\Internal\Text;
use Phil\ContentExpiry\Record\ClosureReason;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Applies the action of a content at its date, and closes what was planned for one that is gone. It checks no right: the
 * scheduler and the application's own processes call it.
 */
final readonly class Expiration
{
    private const int BATCH = 100;

    public function __construct(
        private ExpiryStore $store,
        private ContentInspector $inspector,
        private ExpirySchedule $schedule,
        private ExpiryActions $actions,
        private ClockInterface $clock,
        private EventDispatcherInterface $events,
    ) {
    }

    /**
     * @throws ContentGone     when the content no longer exists
     * @throws NothingToExpire when its date moved, was removed, or was already applied
     * @throws ActionRefused   when the content does not allow the action now
     * @throws InvalidExpiry   when the application no longer offers the action
     */
    public function expire(Publication $publication): void
    {
        if (null === $this->inspector->inspect($publication)) {
            throw ContentGone::named(Text::name($publication));
        }

        $now = Instant::of($this->clock->now());
        $record = $this->store->find($publication);

        if (!$record instanceof ExpiryRecord || $record->isClosed() || null === $record->action || $record->expiredAt instanceof DateTimeImmutable || !$record->expiresAt instanceof DateTimeImmutable || $record->expiresAt > $now) {
            throw NothingToExpire::for(Text::name($publication));
        }

        $action = $this->actions->get($record->action);
        $expired = $record->expired($now);

        $this->store->atomically(function () use ($action, $record, $expired): void {
            // Nobody is asked to verify what readers no longer see.
            $this->store->save($action->hides() ? $expired->dueForReview(null, null) : $expired);
            $action->apply($record->publication, $record->target);
        });
        $this->events->dispatch(new ContentExpired($publication, $record->action, $record->target));
    }

    /**
     * Closes the record of a content that no longer exists, and says why: its planned publication never came because it
     * was deleted. Returns whether it is gone.
     *
     * @param bool $cancelPlans whether its planned transitions are cancelled; not from the run that is applying one
     */
    public function closeIfGone(Publication $publication, bool $cancelPlans = true): bool
    {
        if (null !== $this->inspector->inspect($publication)) {
            return false;
        }

        $now = Instant::of($this->clock->now());
        $record = $this->store->find($publication) ?? new ExpiryRecord($publication);

        if ($record->isClosed()) {
            return true;
        }

        $this->store->atomically(function () use ($publication, $record, $now, $cancelPlans): void {
            $this->store->save($record->closed($now, ClosureReason::ContentDeleted));

            if ($cancelPlans) {
                $this->schedule->cancel($publication);
            }
        });
        $this->events->dispatch(new ExpiryClosed($publication, ClosureReason::ContentDeleted));

        return true;
    }

    /**
     * Goes through every open record and closes those whose content is gone; returns how many.
     */
    public function closeGone(): int
    {
        $closed = 0;
        $after = null;

        do {
            $records = $this->store->openAfter($after, self::BATCH);

            foreach ($records as $record) {
                $after = $record->publication;

                try {
                    $closed += $this->closeIfGone($after) ? 1 : 0;
                } catch (ContentChanged) {
                    // The scheduler is closing it, or the next run will.
                }
            }
        } while (self::BATCH === \count($records));

        return $closed;
    }
}
