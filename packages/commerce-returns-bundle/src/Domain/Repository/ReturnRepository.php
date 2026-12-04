<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Domain\Repository;

use DateTimeImmutable;
use Phil\CommerceReturnsBundle\Domain\Model\ReturnCreditNote;
use Phil\CommerceReturnsBundle\Domain\Model\ReturnRequest;

interface ReturnRepository
{
    public function findReturn(string $id): ?ReturnRequest;

    public function addReturn(ReturnRequest $return): void;

    /**
     * Takes the lock of an order's returns within the unit of work, before its returns are read: of two requests of one
     * order made at once, the second's write is refused, so that both cannot hold the same units. The Doctrine adapter
     * changes the order's row of `phil_commerce_return_order_lock`; the refused flush throws Doctrine's
     * `OptimisticLockException`, or `UniqueConstraintViolationException` for the first request of an order, and the
     * caller retries that unit of work. An adapter of the application's own takes a lock or compares and swaps a
     * version in the same transaction as the return it adds.
     */
    public function lockOrder(string $orderNumber): void;

    /**
     * @return list<ReturnRequest> every return of the order, oldest first
     */
    public function returnsOf(string $orderNumber): array;

    /**
     * @return list<ReturnRequest> the authorized returns that last moved before that moment, oldest first
     */
    public function authorizedBefore(DateTimeImmutable $before): array;

    public function findCreditNote(string $returnId): ?ReturnCreditNote;

    public function addCreditNote(ReturnCreditNote $note): void;
}
