<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Application;

use Closure;
use DateTimeImmutable;
use Phil\EditorialCalendar\EditorialCalendar;
use Phil\EditorialCalendar\Exception\InvalidTransition;
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Domain\Contract\CalendarRepository;
use Phil\EditorialCalendarBundle\Domain\Enum\Refusal;
use Phil\EditorialCalendarBundle\Domain\Event\ItemChanged;
use Phil\EditorialCalendarBundle\Domain\Event\ItemPlanned;
use Phil\EditorialCalendarBundle\Domain\Event\ItemRemoved;
use Phil\EditorialCalendarBundle\Domain\Event\ItemStateChanged;
use Phil\EditorialCalendarBundle\Domain\Exception\InputRefused;
use Phil\EditorialCalendarBundle\Domain\Exception\NotFound;
use Phil\EditorialCalendarBundle\Domain\IdeaContent;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialBatch;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialItem;
use Phil\EditorialCalendarBundle\Domain\Text;
use Phil\Resource\ResourceReference;
use Symfony\Component\Uid\Uuid;

/**
 * Plans the publications: items, their states up to scheduled, their moments and their batches. Publishing is the work
 * of `Publications`. Who may do it is for the caller to check, as the pages do with `CalendarAccess`.
 *
 * Each change names the revision it was made on, and is refused as stale when someone else changed the item or the
 * batch since. The revision of the batch, where a method takes one, is that of the batch whose items the caller checked
 * the rights on: an item scheduled meanwhile would otherwise escape them.
 */
final readonly class EditorialPlanner
{
    public function __construct(
        private CalendarRepository $calendar,
        private LocalTime $time,
        private DispatchedEvents $events = new DispatchedEvents(),
    ) {
    }

    /**
     * Plans a new item, as an idea.
     *
     * @param (Closure(PlannedItem): void)|null $check what refuses, by an exception, the item as it would be saved
     *
     * @throws InputRefused
     */
    public function plan(ItemInput $input, ?Closure $check = null): PlannedItem
    {
        $id = Uuid::v7()->toRfc4122();
        $item = PlannedItem::plan($id, self::content($id, $input->content), Text::title($input->title), Text::language($input->locale), Text::author($input->author), $input->publishAt, Text::section($input->section));

        if ($check instanceof Closure) {
            $check($item);
        }

        $entity = new EditorialItem($item);
        $this->calendar->add($entity);
        $this->events->send(new ItemPlanned($entity->item()));

        return $entity->item();
    }

    /**
     * Changes what an item says, its state unchanged.
     *
     * @param (Closure(PlannedItem, PlannedItem): void)|null $check what refuses, by an exception, the item as it was
     *                                                              and as it would be saved
     *
     * @throws NotFound
     * @throws InputRefused
     */
    public function edit(string $id, int $revision, ItemInput $input, ?Closure $check = null): PlannedItem
    {
        $changed = $this->calendar->changeItem($id, static function (EditorialItem $entity, ?EditorialBatch $batch) use ($revision, $input, $check): void {
            self::refuseStale($revision, $entity->revision());
            $item = $entity->item();
            $content = self::content($item->id, $input->content);
            $at = $batch instanceof EditorialBatch ? $item->publishAt : self::moment($input->publishAt);
            $moved = ($at <=> $item->publishAt) !== 0;

            if (!$item->state->isPending() && ($moved || !$content->equals($item->content))) {
                throw InputRefused::because(Refusal::NotPending);
            }

            if (ItemState::Scheduled === $item->state && !$at instanceof DateTimeImmutable) {
                throw InputRefused::because(Refusal::MomentRequired);
            }

            self::refuseIdea($content, $item->state);
            $edited = PlannedItem::restore($item->id, $content, Text::title($input->title), Text::language($input->locale), Text::author($input->author), $item->state, $at, Text::section($input->section));

            if ($check instanceof Closure) {
                $check($item, $edited);
            }

            $entity->replace($edited);
            $batch?->touch();
        });

        return $this->changed($changed);
    }

    /**
     * Takes an item to another state. Withdrawing it takes it out of its batch.
     *
     * @throws NotFound
     * @throws InputRefused when the workflow does not allow it, and for `published`, which `Publications` does
     */
    public function moveTo(string $id, int $revision, ItemState $state, ?int $batchRevision = null): PlannedItem
    {
        $from = ItemState::Idea;
        $changed = $this->calendar->changeItem($id, function (EditorialItem $entity, ?EditorialBatch $batch, array $members) use ($revision, $state, $batchRevision, &$from): void {
            self::refuseStale($revision, $entity->revision());
            self::refuseStaleBatch($batchRevision, $batch);
            $item = $entity->item();
            $from = $item->state;

            if (ItemState::Published === $state) {
                throw InputRefused::because(Refusal::Transition);
            }

            self::refuseIdea($item->content, $state);
            $calendar = EditorialCalendar::of([$item], $batch instanceof EditorialBatch ? [$batch->of([$item->id])] : []);

            if (ItemState::Scheduled === $state && !$calendar->moment($item) instanceof DateTimeImmutable) {
                throw InputRefused::because(Refusal::MomentRequired);
            }

            try {
                $entity->replace($calendar->transition($item->id, $state)->item($item->id));
            } catch (InvalidTransition $invalidTransition) {
                throw InputRefused::because(Refusal::Transition, previous: $invalidTransition);
            }

            if (ItemState::Withdrawn === $state && $batch instanceof EditorialBatch) {
                $this->takeOut($entity, $batch, $members);
            } else {
                $batch?->touch();
            }
        });
        $item = $changed->item();
        $this->events->send(new ItemStateChanged($item, $from));

        return $item;
    }

    /**
     * Plans an item for another moment, or for none.
     *
     * @throws NotFound
     * @throws InputRefused when it is in a batch, published or withdrawn, or scheduled and left without a moment
     */
    public function reschedule(string $id, int $revision, ?DateTimeImmutable $at): PlannedItem
    {
        return $this->changed($this->move($id, $revision, static fn (PlannedItem $item): ?DateTimeImmutable => $at));
    }

    /**
     * Moves an item to another day, `Y-m-d` in the time zone of the calendar, at the same local time; noon when it had
     * no moment.
     *
     * @throws NotFound
     * @throws InputRefused as `reschedule()`, or when the day is not one
     */
    public function moveToDay(string $id, int $revision, string $day): PlannedItem
    {
        return $this->changed($this->move($id, $revision, fn (PlannedItem $item): DateTimeImmutable => $this->time->onDay($item->publishAt, $day)));
    }

    /**
     * Deletes an item; a batch left empty goes with it. The content stays.
     *
     * @throws NotFound
     * @throws InputRefused
     */
    public function remove(string $id, int $revision, ?int $batchRevision = null): void
    {
        $removed = $this->calendar->changeItem($id, function (EditorialItem $entity, ?EditorialBatch $batch, array $members) use ($revision, $batchRevision): void {
            self::refuseStale($revision, $entity->revision());
            self::refuseStaleBatch($batchRevision, $batch);

            if ($batch instanceof EditorialBatch) {
                $this->takeOut($entity, $batch, $members);
            }

            $this->calendar->removeItem($entity);
        });
        $this->events->send(new ItemRemoved($removed->item()));
    }

    /**
     * Creates a batch with a first item: a batch is never empty. Without a moment, it is published by hand.
     *
     * @return string the identifier of the batch
     *
     * @throws NotFound
     * @throws InputRefused
     */
    public function startBatch(string $title, ?DateTimeImmutable $at, string $item, int $revision): string
    {
        $batch = new EditorialBatch(Uuid::v7()->toRfc4122(), $title, self::moment($at));
        $this->putIn($item, $revision, $batch);

        return $batch->id;
    }

    /**
     * Puts an item in a batch, whose moment it takes.
     *
     * @throws NotFound
     * @throws InputRefused when it is in another batch or no longer to publish, or the batch is full or published
     */
    public function joinBatch(string $item, int $revision, string $batch, ?int $batchRevision = null): PlannedItem
    {
        return $this->putIn($item, $revision, $batch, $batchRevision);
    }

    /**
     * Takes an item out of its batch: it is planned for the moment of the batch, when that has one, and an item that was
     * scheduled is only ready, so that it does not go out alone. A batch left empty is deleted.
     *
     * @throws NotFound
     * @throws InputRefused
     */
    public function leaveBatch(string $item, int $revision, ?int $batchRevision = null): PlannedItem
    {
        $from = ItemState::Idea;
        $changed = $this->calendar->changeItem($item, function (EditorialItem $entity, ?EditorialBatch $batch, array $members) use ($revision, $batchRevision, &$from): void {
            self::refuseStale($revision, $entity->revision());
            self::refuseStaleBatch($batchRevision, $batch);
            $from = $entity->state();
            self::refuseDone($entity);

            if (!$batch instanceof EditorialBatch) {
                throw InputRefused::because(Refusal::Stale);
            }

            $this->takeOut($entity, $batch, $members);
        });
        $this->left([[$changed, $from]]);

        return $changed->item();
    }

    /**
     * Gives a batch another title or another moment, or none.
     *
     * @throws NotFound
     * @throws InputRefused when one of its items is published
     */
    public function changeBatch(string $id, int $revision, string $title, ?DateTimeImmutable $at): void
    {
        $this->calendar->changeBatch($id, static function (EditorialBatch $batch, array $items) use ($revision, $title, $at): void {
            self::refuseStale($revision, $batch->revision());
            self::refusePublished($items);
            $batch->change($title, self::moment($at));
        });
    }

    /**
     * Deletes a batch; its items stay, as `leaveBatch()` leaves them.
     *
     * @throws NotFound
     * @throws InputRefused when one of its items is published
     */
    public function removeBatch(string $id, int $revision): void
    {
        $left = [];
        $this->calendar->changeBatch($id, function (EditorialBatch $batch, array $items) use ($revision, &$left): void {
            self::refuseStale($revision, $batch->revision());
            self::refusePublished($items);

            foreach ($items as $entity) {
                $left[] = [$entity, $entity->state()];
                $this->release($entity, $batch);
            }

            $this->calendar->removeBatch($batch);
        });
        $this->left($left);
    }

    /**
     * @param callable(PlannedItem): ?DateTimeImmutable $where
     *
     * @throws NotFound
     * @throws InputRefused
     */
    private function move(string $id, int $revision, callable $where): EditorialItem
    {
        return $this->calendar->changeItem($id, static function (EditorialItem $entity, ?EditorialBatch $batch) use ($revision, $where): void {
            self::refuseStale($revision, $entity->revision());

            if ($batch instanceof EditorialBatch) {
                throw InputRefused::because(Refusal::InBatch);
            }

            self::refuseDone($entity);
            $item = $entity->item();
            $at = self::moment($where($item));

            if (ItemState::Scheduled === $item->state && !$at instanceof DateTimeImmutable) {
                throw InputRefused::because(Refusal::MomentRequired);
            }

            $entity->replace($item->reschedule($at));
        });
    }

    /**
     * @throws NotFound
     * @throws InputRefused
     */
    private function putIn(string $item, int $revision, EditorialBatch|string $batch, ?int $batchRevision = null): PlannedItem
    {
        $joined = $this->calendar->join($item, $batch, static function (EditorialItem $entity, EditorialBatch $batch, array $members) use ($revision, $batchRevision): void {
            self::refuseStale($revision, $entity->revision());
            self::refuseStaleBatch($batchRevision, $batch);
            self::refuseDone($entity);

            if (null !== $entity->batch()) {
                throw InputRefused::because(Refusal::InOtherBatch);
            }

            if (\count($members) >= EditorialBatch::MAX_ITEMS) {
                throw InputRefused::because(Refusal::BatchFull, ['%max%' => EditorialBatch::MAX_ITEMS]);
            }

            self::refusePublished($members);
            $entity->joinBatch($batch->id, [] === $members ? 1 : max(array_map(static fn (EditorialItem $member): int => $member->batchPlace(), $members)) + 1);
            $batch->touch();
        });

        return $this->changed($joined);
    }

    /**
     * @param array<EditorialItem> $members the items of the batch, read under its lock: an earlier reading may miss one
     *                                      that just joined, which a batch deleted as empty would leave without a place
     */
    private function takeOut(EditorialItem $entity, EditorialBatch $batch, array $members): void
    {
        $this->release($entity, $batch);

        if (array_all($members, static fn (EditorialItem $member): bool => $member->id === $entity->id)) {
            $this->calendar->removeBatch($batch);
        } else {
            $batch->touch();
        }
    }

    private function release(EditorialItem $entity, EditorialBatch $batch): void
    {
        $item = $entity->item();

        if ($item->state->isPending()) {
            $item = ItemState::Scheduled === $item->state ? $item->transitionTo(ItemState::Ready) : $item;
            $entity->replace($item->reschedule($batch->publishAt() ?? $item->publishAt));
        }

        $entity->leaveBatch();
    }

    /**
     * @param list<array{EditorialItem, ItemState}> $items
     */
    private function left(array $items): void
    {
        foreach ($items as [$entity, $from]) {
            $item = $entity->item();
            $this->events->send($from === $item->state ? new ItemChanged($item) : new ItemStateChanged($item, $from));
        }
    }

    private function changed(EditorialItem $entity): PlannedItem
    {
        $item = $entity->item();
        $this->events->send(new ItemChanged($item));

        return $item;
    }

    /**
     * @throws InputRefused
     */
    private static function content(string $item, ?string $value): ResourceReference
    {
        $content = Text::content($value) ?? IdeaContent::of($item);

        return !IdeaContent::is($content) || $content->equals(IdeaContent::of($item)) ? $content : throw InputRefused::because(Refusal::Content);
    }

    private static function moment(?DateTimeImmutable $at): ?DateTimeImmutable
    {
        return $at instanceof DateTimeImmutable ? Text::utc($at) : null;
    }

    /**
     * @throws InputRefused
     */
    private static function refuseStale(int $given, int $current): void
    {
        if ($given !== $current) {
            throw InputRefused::because(Refusal::Stale);
        }
    }

    /**
     * @throws InputRefused
     */
    private static function refuseStaleBatch(?int $given, ?EditorialBatch $batch): void
    {
        if (null !== $given && $given !== $batch?->revision()) {
            throw InputRefused::because(Refusal::Stale);
        }
    }

    /**
     * @throws InputRefused
     */
    private static function refuseIdea(ResourceReference $content, ItemState $state): void
    {
        if (IdeaContent::is($content) && \in_array($state, [ItemState::Ready, ItemState::Scheduled, ItemState::Published], true)) {
            throw InputRefused::because(Refusal::NoContent);
        }
    }

    /**
     * @throws InputRefused
     */
    private static function refuseDone(EditorialItem $entity): void
    {
        if (!$entity->state()->isPending()) {
            throw InputRefused::because(Refusal::NotPending);
        }
    }

    /**
     * @param array<EditorialItem> $items
     *
     * @throws InputRefused
     */
    private static function refusePublished(array $items): void
    {
        if (array_any($items, static fn (EditorialItem $entity): bool => ItemState::Published === $entity->state())) {
            throw InputRefused::because(Refusal::BatchDone);
        }
    }
}
