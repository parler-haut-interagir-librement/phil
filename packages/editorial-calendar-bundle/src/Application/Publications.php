<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Application;

use DateTimeImmutable;
use Phil\EditorialCalendar\EditorialCalendar;
use Phil\EditorialCalendar\Exception\BatchFailed;
use Phil\EditorialCalendar\Exception\InvalidTransition;
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Application\Contract\ContentPublisher;
use Phil\EditorialCalendarBundle\Domain\Contract\CalendarRepository;
use Phil\EditorialCalendarBundle\Domain\DueEntry;
use Phil\EditorialCalendarBundle\Domain\Enum\Refusal;
use Phil\EditorialCalendarBundle\Domain\Event\BatchPublished;
use Phil\EditorialCalendarBundle\Domain\Event\ItemStateChanged;
use Phil\EditorialCalendarBundle\Domain\Event\PublicationFailed;
use Phil\EditorialCalendarBundle\Domain\Exception\EditorialCalendarBundleException;
use Phil\EditorialCalendarBundle\Domain\Exception\InputRefused;
use Phil\EditorialCalendarBundle\Domain\Exception\NotFound;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialBatch;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialItem;
use Phil\EditorialCalendarBundle\Domain\Text;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Publishes the items and the batches, by hand or once their moment has come. The publisher of the application and the
 * calendar go together, in one transaction: a batch is published whole, or not at all.
 *
 * Without a publisher the calendar only records what people publish elsewhere, and nothing goes out alone.
 */
final readonly class Publications
{
    public function __construct(
        private CalendarRepository $calendar,
        private ClockInterface $clock,
        private ?ContentPublisher $publisher = null,
        private int $maxAttempts = 3,
        private ?EventDispatcherInterface $dispatcher = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Whether the bundle publishes the contents itself.
     */
    public function isAutomatic(): bool
    {
        return $this->publisher instanceof ContentPublisher;
    }

    /**
     * Whether an item or a batch failed as often as allowed, and waits for a person.
     */
    public function isSpent(int $attempts): bool
    {
        return $attempts >= $this->maxAttempts;
    }

    /**
     * Publishes an item now.
     *
     * @throws NotFound
     * @throws InputRefused when it is not ready, is in a batch, changed since the revision, or its publisher failed
     */
    public function publishItem(string $id, int $revision): void
    {
        $this->announce($this->refusing(fn (): array => $this->applyItem($id, $this->clock->now(), $revision)));
    }

    /**
     * Publishes a batch now, even before its moment.
     *
     * @throws NotFound
     * @throws InputRefused when an item is not ready, the batch changed since the revision, or a publisher failed
     */
    public function publishBatch(string $id, int $revision): void
    {
        $this->announce($this->refusing(fn (): array => $this->applyBatch($id, $this->clock->now(), $revision)));
    }

    /**
     * Publishes what is scheduled and due, in the order of the moments, at most so many. A failure is counted, and
     * tried again at the next run until the attempts are spent.
     */
    public function publishDue(int $limit = 100): RunReport
    {
        if (!$this->isAutomatic()) {
            return new RunReport();
        }

        [$published, $failed] = [0, 0];

        foreach ($this->calendar->due($this->clock->now(), $this->maxAttempts, max(1, $limit)) as $entry) {
            $done = [];

            try {
                $done = $entry->batch ? $this->applyBatch($entry->id, $this->clock->now()) : $this->applyItem($entry->id, $this->clock->now());
            } catch (Throwable $cause) {
                // Deleted, or put in a batch, since the list was read: nothing failed.
                if (!$cause instanceof NotFound && (!$cause instanceof InputRefused || Refusal::Stale !== $cause->refusal)) {
                    ++$failed;
                    $this->fail($entry, $cause);
                }
            }

            // Outside of the try: the listener of a publication done does not make it a failure.
            if ([] !== $done) {
                ++$published;
                $this->announce($done);
            }

            if (!$this->calendar->isUsable()) {
                return new RunReport($published, $failed, true);
            }
        }

        return new RunReport($published, $failed);
    }

    /**
     * @return list<object> the events to dispatch once saved; none when a run finds the item changed meanwhile
     *
     * @throws NotFound
     * @throws InputRefused
     */
    private function applyItem(string $id, DateTimeImmutable $now, ?int $revision = null): array
    {
        $events = [];
        $this->calendar->changeItem($id, function (EditorialItem $entity, ?EditorialBatch $batch) use ($now, $revision, &$events): void {
            $item = $entity->item();

            if (null === $revision && ($batch instanceof EditorialBatch || !self::isDue($item->state, $item->publishAt, $now))) {
                return;
            }

            if (null !== $revision && $revision !== $entity->revision()) {
                throw InputRefused::because(Refusal::Stale);
            }

            if ($batch instanceof EditorialBatch) {
                throw InputRefused::because(Refusal::InBatch);
            }

            try {
                $published = $item->transitionTo(ItemState::Published, Text::utc($now));
            } catch (InvalidTransition $invalidTransition) {
                throw InputRefused::because(Refusal::Transition, previous: $invalidTransition);
            }

            $this->publisher?->publish($published);
            $entity->replace($published);
            $events[] = new ItemStateChanged($published, $item->state);
        });

        return $events;
    }

    /**
     * @return list<object>
     *
     * @throws NotFound
     * @throws InputRefused
     */
    private function applyBatch(string $id, DateTimeImmutable $now, ?int $revision = null): array
    {
        $events = [];
        $this->calendar->changeBatch($id, function (EditorialBatch $batch, array $entities) use ($now, $revision, &$events): void {
            if (null === $revision && !array_all($entities, static fn (EditorialItem $entity): bool => self::isDue($entity->state(), $batch->publishAt(), $now))) {
                return;
            }

            if (null !== $revision && $revision !== $batch->revision()) {
                throw InputRefused::because(Refusal::Stale);
            }

            $items = array_map(static fn (EditorialItem $entity): PlannedItem => $entity->item(), $entities);
            $ids = array_column($items, 'id');

            if ([] === $ids) {
                return;
            }

            $calendar = EditorialCalendar::of($items, [$batch->of($ids)]);

            try {
                $applied = $calendar->applyBatch($batch->id, Text::utc($now));
            } catch (BatchFailed $batchFailed) {
                throw InputRefused::because(Refusal::BatchItem, ['%title%' => $calendar->item($batchFailed->item)->title], $batchFailed);
            }

            foreach ($entities as $entity) {
                $published = $applied->item($entity->id);
                $this->publisher?->publish($published);
                $events[] = new ItemStateChanged($published, $entity->state());
                $entity->replace($published);
            }

            // As an item does: without a moment, a batch published by hand would be on no page.
            $batch->change($batch->title(), $now);
            $events[] = new BatchPublished($batch->of($ids));
        });

        return $events;
    }

    private static function isDue(ItemState $state, ?DateTimeImmutable $at, DateTimeImmutable $now): bool
    {
        return ItemState::Scheduled === $state && $at instanceof DateTimeImmutable && $at <= $now;
    }

    /**
     * A failure of the publisher as a refusal the page can show; its reason goes to the log only.
     *
     * @param callable(): list<object> $publish
     *
     * @return list<object>
     *
     * @throws NotFound
     * @throws InputRefused
     */
    private function refusing(callable $publish): array
    {
        try {
            return $publish();
        } catch (EditorialCalendarBundleException $refused) {
            throw $refused;
        } catch (Throwable $cause) {
            $this->logger?->error('A publication by hand failed.', ['exception' => $cause]);

            throw InputRefused::because(Refusal::Publisher, previous: $cause);
        }
    }

    private function fail(DueEntry $entry, Throwable $cause): void
    {
        $this->calendar->recordFailure($entry);
        $last = $this->isSpent($entry->attempts + 1);
        $this->logger?->error($last ? 'A due publication failed for the last time.' : 'A due publication failed.', ['id' => $entry->id, 'batch' => $entry->batch, 'exception' => $cause]);
        $this->dispatcher?->dispatch(new PublicationFailed($entry->id, $entry->batch, $last, $cause));
    }

    /**
     * @param list<object> $events
     */
    private function announce(array $events): void
    {
        foreach ($events as $event) {
            $this->dispatcher?->dispatch($event);
        }
    }
}
