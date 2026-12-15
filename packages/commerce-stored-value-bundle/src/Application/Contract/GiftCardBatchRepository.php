<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Application\Contract;

use Phil\CommerceStoredValueBundle\Domain\Model\GiftCardBatch;
use Phil\CommerceStoredValueBundle\Domain\Model\Instrument;
use Phil\CommerceStoredValueBundle\Domain\Model\Movement;

/**
 * Batches of gift cards and their cards. `Infrastructure\Doctrine\DoctrineStoredValueRepository` is the Doctrine
 * adapter.
 */
interface GiftCardBatchRepository
{
    /**
     * Stores at once, all or none, the batch and its cards, each with its `Issued` movement — in a transaction of its
     * own, or nested in the caller's. Returns false, storing none, when a batch of the same label was stored first, in
     * the same unit of work or by another request: a check the store makes atomic, never by reading first.
     *
     * @param non-empty-list<array{Instrument, Movement}> $cards
     */
    public function addBatch(GiftCardBatch $batch, array $cards): bool;

    public function batchLabelled(string $label): ?GiftCardBatch;

    /**
     * The cards of the batch, whatever their state, oldest first.
     *
     * @return list<Instrument>
     */
    public function cardsInBatch(GiftCardBatch $batch): array;
}
