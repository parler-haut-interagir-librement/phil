<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Domain\Contract;

use Closure;
use DateTimeImmutable;
use Phil\EditorialCalendar\AuthorId;
use Phil\EditorialCalendarBundle\Domain\CalendarWindow;
use Phil\EditorialCalendarBundle\Domain\DueEntry;
use Phil\EditorialCalendarBundle\Domain\Exception\InputRefused;
use Phil\EditorialCalendarBundle\Domain\Exception\NotFound;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialBatch;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialItem;

/**
 * Where the items and the batches are kept.
 */
interface CalendarRepository
{
    public function add(EditorialItem $item): void;

    public function item(string $id): ?EditorialItem;

    public function batch(string $id): ?EditorialBatch;

    /**
     * The items of a batch, in its order.
     *
     * @return list<EditorialItem>
     */
    public function itemsOf(string $batch): array;

    /**
     * The items alone and the batches planned from `$from`, included, to `$to`, excluded, at most so many of each,
     * without the withdrawn items.
     */
    public function between(DateTimeImmutable $from, DateTimeImmutable $to, int $limit): CalendarWindow;

    /**
     * The items still to publish that have no moment and no batch, the oldest first.
     *
     * @return list<EditorialItem>
     */
    public function unplaced(int $limit, int $offset = 0): array;

    public function countUnplaced(): int;

    /**
     * The batches that still hold an item to publish, by moment, those published by hand last.
     *
     * @return list<EditorialBatch>
     */
    public function openBatches(int $limit, int $offset = 0): array;

    public function countOpenBatches(): int;

    /**
     * Changes an item under its lock and those of its batch, in one transaction: an exception undoes everything.
     *
     * @param Closure(EditorialItem, EditorialBatch|null, list<EditorialItem>): void $change receives every item of the batch, this one included
     *
     * @throws NotFound
     * @throws InputRefused when the change refuses, or the item changed batch at the same instant
     */
    public function changeItem(string $id, Closure $change): EditorialItem;

    /**
     * Changes a batch and its items under their locks, in one transaction: an exception undoes everything.
     *
     * @param Closure(EditorialBatch, list<EditorialItem>): void $change
     *
     * @throws NotFound
     * @throws InputRefused when the change refuses
     */
    public function changeBatch(string $id, Closure $change): EditorialBatch;

    /**
     * Puts an item in a batch, both under their locks; a batch given as an entity is added.
     *
     * @param Closure(EditorialItem, EditorialBatch, list<EditorialItem>): void $join receives the items already in the batch
     *
     * @throws NotFound
     * @throws InputRefused when the change refuses
     */
    public function join(string $item, EditorialBatch|string $batch, Closure $join): EditorialItem;

    /**
     * Deletes an item; to call inside `changeItem()`.
     */
    public function removeItem(EditorialItem $item): void;

    /**
     * Deletes a batch, not its items; to call inside `changeItem()` or `changeBatch()`.
     */
    public function removeBatch(EditorialBatch $batch): void;

    /**
     * The items alone, scheduled, and the batches whose items are all scheduled, whose moment has come and whose
     * attempts are not spent, in the order of their moments.
     *
     * @return list<DueEntry>
     */
    public function due(DateTimeImmutable $now, int $maxAttempts, int $limit): array;

    /**
     * Counts a failed publication, even when a failed flush closed the store, and lets go of every change not saved.
     */
    public function recordFailure(DueEntry $entry): void;

    /**
     * Whether the store can still load and save.
     */
    public function isUsable(): bool;

    /**
     * The items of an author, by identifier, after one of them.
     *
     * @return list<EditorialItem>
     */
    public function ofAuthor(AuthorId $author, int $limit, ?string $after = null): array;

    /**
     * Gives the items of an author to another.
     */
    public function replaceAuthor(AuthorId $author, AuthorId $by): void;
}
