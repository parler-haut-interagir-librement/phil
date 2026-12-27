<?php

declare(strict_types=1);

namespace Phil\ContentExpiry;

use Phil\ContentExpiry\Contract\ContentInspector;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Event\ReviewReminder;
use Phil\ContentExpiry\Exception\ContentChanged;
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
 */
final readonly class Reminders
{
    public function __construct(
        private ExpiryStore $store,
        private ContentInspector $inspector,
        private ClockInterface $clock,
        private EventDispatcherInterface $events,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @param int<1, 1000> $limit
     */
    public function run(int $limit = 100): ReminderReport
    {
        $now = Instant::of($this->clock->now());
        $sent = 0;
        $failed = 0;

        foreach ($this->store->dueForReminder($now, $limit) as $record) {
            if (null === $record->nextReviewAt) {
                continue;
            }

            $isOverdue = $record->nextReviewAt <= $now;
            $isOnline = true === $this->inspector->inspect($record->publication)?->isOnline();

            try {
                $claimed = $this->store->save($isOnline ? $record->remindedOf($isOverdue ? ReminderStage::Overdue : ReminderStage::Soon) : $record->dueForReview(null, null));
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
                $this->logger?->error('A review reminder was not sent.', ['content' => $record->publication->reference->toString(), 'locale' => $record->publication->locale->value, 'exception' => $throwable]);

                try {
                    $this->store->save($claimed->remindedOf($record->reminded));
                } catch (ContentChanged) {
                    // Verified in the meantime: nothing is due any more.
                }
            }
        }

        return new ReminderReport($sent, $failed);
    }
}
