<?php

declare(strict_types=1);

namespace Phil\ContentExpiry;

use Phil\ContentExpiry\Contract\ContentInspector;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Event\ReviewReminder;
use Phil\ContentExpiry\Exception\ContentChanged;
use Phil\ContentExpiry\Exception\InvalidExpiry;
use Phil\ContentExpiry\Internal\Instant;
use Phil\ContentExpiry\Record\ReminderStage;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Tells reviewers that a verification lapses soon, then that it has lapsed: once each, whatever the number of runs. A
 * reminder is marked sent before it is sent, so two runs at once never send it twice. A content that is offline is not
 * verified: its delay is left out until it is online again.
 *
 * A reminder that keeps failing is given up on, and its record says so: one that always fails would take the place of
 * another at each run.
 */
final readonly class Reminders
{
    public const int MAX_ATTEMPTS = 5;

    /**
     * @param int $maxAttempts the runs that try to send one reminder, from 1
     *
     * @throws InvalidExpiry
     */
    public function __construct(
        private ExpiryStore $store,
        private ContentInspector $inspector,
        private ClockInterface $clock,
        private EventDispatcherInterface $events,
        private ?LoggerInterface $logger = null,
        private int $maxAttempts = self::MAX_ATTEMPTS,
    ) {
        if ($maxAttempts < 1) {
            throw InvalidExpiry::because('A reminder is tried at least once.');
        }
    }

    /**
     * @param int<1, 1000> $limit
     */
    public function run(int $limit = 100): ReminderReport
    {
        $now = Instant::of($this->clock->now());
        $sent = 0;
        $failed = 0;
        $givenUp = 0;

        foreach ($this->store->dueForReminder($now, $limit) as $record) {
            if (null === $record->nextReviewAt) {
                continue;
            }

            $isOverdue = $record->nextReviewAt <= $now;
            $stage = $isOverdue ? ReminderStage::Overdue : ReminderStage::Soon;
            $isOnline = true === $this->inspector->inspect($record->publication)?->isOnline();

            try {
                $claimed = $this->store->save($isOnline ? $record->remindedOf($stage) : $record->dueForReview(null, null));
            } catch (ContentChanged) {
                // Another run took it, or someone has just verified the content.
                continue;
            }

            if (!$isOnline) {
                continue;
            }

            try {
                $this->events->dispatch(new ReviewReminder($record->publication, $record->reviewer, $record->nextReviewAt, $isOverdue));
                ++$sent;
            } catch (Throwable $throwable) {
                ++$failed;
                $isLast = $record->reminderFailures + 1 >= $this->maxAttempts;
                $givenUp += $isLast ? 1 : 0;
                $this->logger?->error($isLast ? 'A review reminder was given up on.' : 'A review reminder was not sent.', ['content' => $record->publication->reference->toString(), 'locale' => $record->publication->locale->value, 'exception' => $throwable]);

                try {
                    $this->store->save($isLast ? $claimed->reminderGivenUp($now) : $claimed->reminderFailed($record));
                } catch (ContentChanged) {
                    // Verified in the meantime: nothing is due any more.
                }
            }
        }

        return new ReminderReport($sent, $failed, $givenUp);
    }
}
