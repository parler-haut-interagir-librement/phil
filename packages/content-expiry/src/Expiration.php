<?php

declare(strict_types=1);

namespace Phil\ContentExpiry;

use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentExpiry\Action\ExpiryActions;
use Phil\ContentExpiry\Contract\ContentFacts;
use Phil\ContentExpiry\Contract\ContentInspector;
use Phil\ContentExpiry\Contract\ExpiryAction;
use Phil\ContentExpiry\Contract\ExpirySchedule;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Event\ContentExpired;
use Phil\ContentExpiry\Event\ExpiryClosed;
use Phil\ContentExpiry\Exception\ActionRefused;
use Phil\ContentExpiry\Exception\ContentChanged;
use Phil\ContentExpiry\Exception\ContentExpiryException;
use Phil\ContentExpiry\Exception\ContentGone;
use Phil\ContentExpiry\Exception\InvalidExpiry;
use Phil\ContentExpiry\Exception\NothingToExpire;
use Phil\ContentExpiry\Internal\Announcer;
use Phil\ContentExpiry\Internal\Instant;
use Phil\ContentExpiry\Internal\Text;
use Phil\ContentExpiry\Record\ClosureReason;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Applies the action of a content at its date, and closes what was planned for one that is gone. It checks no right: the
 * scheduler and the application's own processes call it.
 */
final readonly class Expiration
{
    private const int BATCH = 100;

    private const string UNEXPECTED = 'An unexpected error stopped the action. The log has the details.';

    private Announcer $announcer;

    public function __construct(
        private ExpiryStore $store,
        private ContentInspector $inspector,
        private ExpirySchedule $schedule,
        private ExpiryActions $actions,
        private ClockInterface $clock,
        EventDispatcherInterface $events,
        private ?LoggerInterface $logger = null,
    ) {
        $this->announcer = new Announcer($events, $logger);
    }

    /**
     * A failure is kept on the record, for the warning of the daily run and the panel of the dates, then thrown. Only a
     * refusal of this library gives its message there.
     *
     * @throws ContentGone     when the content no longer exists
     * @throws NothingToExpire when its date moved, was removed, or was already applied
     * @throws ActionRefused   when the content does not allow the action now
     * @throws InvalidExpiry   when the application no longer offers the action
     */
    public function expire(Publication $publication): void
    {
        if (!$this->inspector->inspect($publication) instanceof ContentFacts) {
            throw ContentGone::named(Text::name($publication));
        }

        $now = Instant::of($this->clock->now());
        $record = $this->store->find($publication);

        if (!$record instanceof ExpiryRecord || null === $record->action || !$record->isExpiryDue($now)) {
            throw NothingToExpire::for(Text::name($publication));
        }

        try {
            $this->apply($this->actions->get($record->action), $record, $record->expired($now));
        } catch (Throwable $throwable) {
            $this->keepReason($record, $this->reason($throwable, $record));

            throw $throwable;
        }

        $this->announcer->announce(new ContentExpired($publication, $record->action, $record->target));
    }

    /**
     * Closes the record of a content that no longer exists, and says why: its planned publication never came because it
     * was deleted. Returns whether it is gone.
     *
     * @param bool $cancelPlans whether its planned transitions are cancelled; not from the run that is applying one
     */
    public function closeIfGone(Publication $publication, bool $cancelPlans = true): bool
    {
        if ($this->inspector->inspect($publication) instanceof ContentFacts) {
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
        $this->announcer->announce(new ExpiryClosed($publication, ClosureReason::ContentDeleted));

        return true;
    }

    /**
     * Opens the records of a content that is back from the trash, without their expiry: a person sets another one.
     *
     * @throws ContentChanged when another request changed one of them
     */
    public function restored(ContentReference $reference): void
    {
        $now = Instant::of($this->clock->now());

        $this->store->atomically(function () use ($reference, $now): void {
            foreach ($this->store->findAll($reference) as $record) {
                $this->store->save($record->restored($now));
                $this->schedule->cancel($record->publication, ExpirySchedule::EXPIRE);
            }
        });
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

    private function apply(ExpiryAction $action, ExpiryRecord $record, ExpiryRecord $expired): void
    {
        $this->store->atomically(function () use ($action, $record, $expired): void {
            // Nobody is asked to verify what readers no longer see.
            $this->store->save($action->hides() ? $expired->dueForReview(null, null) : $expired);
            $action->apply($record->publication, $record->target);
        });
    }

    /**
     * The message of another error may name a file, a server or a person: it goes to the log alone.
     */
    private function reason(Throwable $throwable, ExpiryRecord $record): string
    {
        if ($throwable instanceof ContentExpiryException) {
            return Text::reason($throwable->getMessage());
        }

        $this->logger?->error('The action of an expiry failed.', ['content' => Text::name($record->publication), 'action' => $record->action, 'exception' => $throwable]);

        return self::UNEXPECTED;
    }

    private function keepReason(ExpiryRecord $record, string $reason): void
    {
        if ($reason === $record->blockedReason) {
            return;
        }

        try {
            $this->store->save($record->blocked($reason));
        } catch (ContentChanged) {
            // Someone moved or removed its date in the meantime.
        }
    }
}
