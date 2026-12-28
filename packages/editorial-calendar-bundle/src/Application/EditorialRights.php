<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Application;

use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Application\Contract\CalendarAccess;

/**
 * What the answers of `CalendarAccess` allow. What is scheduled goes out alone, so scheduling is publishing: only who
 * may publish touches an item scheduled or published, or a batch that holds one.
 */
final readonly class EditorialRights
{
    public function __construct(
        private CalendarAccess $access,
    ) {
    }

    public function mayChange(PlannedItem $item): bool
    {
        return $this->access->mayPlan($item) && (!$this->isPublishing($item->state) || $this->access->mayPublish($item));
    }

    /**
     * Whether an item may be planned as it would be saved: its section, its author and its content count.
     */
    public function mayAdd(PlannedItem $item): bool
    {
        return $this->access->mayPlan() && $this->access->mayPlan($item);
    }

    /**
     * Whether an item may be saved as something else. The rights hold on what it was and on what it becomes, and another
     * section or author does not give the right to publish it to who had none.
     */
    public function mayReplace(PlannedItem $item, PlannedItem $edited): bool
    {
        if (!$this->mayChange($item) || !$this->mayChange($edited)) {
            return false;
        }

        $unmoved = PlannedItem::restore($edited->id, $edited->content, $edited->title, $edited->locale, $item->author, $edited->state, $edited->publishAt, $item->section);

        return !$this->access->mayPublish($edited) || $this->access->mayPublish($unmoved);
    }

    /**
     * @param list<PlannedItem> $items the items of the batch
     */
    public function mayChangeBatch(array $items): bool
    {
        return array_all($items, $this->mayChange(...));
    }

    /**
     * Whether an item may leave a batch, withdrawn or deleted included. The one not ready holds the batch back: without
     * it, the items scheduled go out.
     *
     * @param list<PlannedItem> $items the items of the batch; none for an item alone
     */
    public function mayLeaveBatch(array $items): bool
    {
        return array_all($items, fn (PlannedItem $item): bool => !$this->isPublishing($item->state) || $this->access->mayPublish($item));
    }

    /**
     * @param list<PlannedItem> $items the items of the batch
     */
    public function mayPublishBatch(array $items): bool
    {
        return array_all($items, $this->access->mayPublish(...));
    }

    public function mayMoveTo(PlannedItem $item, ItemState $state): bool
    {
        return $this->isPublishing($item->state) || $this->isPublishing($state) ? $this->access->mayPublish($item) : $this->access->mayPlan($item);
    }

    /**
     * The states the workflow and the rights let an item go to.
     *
     * @param list<PlannedItem> $batch the items of its batch, with which only it is then published; none when it is alone
     *
     * @return list<ItemState>
     */
    public function nextStates(PlannedItem $item, array $batch = []): array
    {
        return array_values(array_filter(ItemState::cases(), fn (ItemState $state): bool => $item->state->canBecome($state) && $this->mayMoveTo($item, $state) && match ($state) {
            ItemState::Published => [] === $batch,
            ItemState::Withdrawn => $this->mayLeaveBatch($batch),
            default => true,
        }));
    }

    private function isPublishing(ItemState $state): bool
    {
        return ItemState::Scheduled === $state || ItemState::Published === $state;
    }
}
