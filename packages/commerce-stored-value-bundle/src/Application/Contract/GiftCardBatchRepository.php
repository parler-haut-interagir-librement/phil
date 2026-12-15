<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Application\Contract;

use Phil\CommerceStoredValueBundle\Domain\Model\Instrument;

/**
 * The gift cards issued in a batch, found by its label. `Infrastructure\Doctrine\DoctrineStoredValueRepository` is the
 * Doctrine adapter.
 */
interface GiftCardBatchRepository
{
    /**
     * The cards stored under the label, whatever their state, oldest first.
     *
     * @return list<Instrument>
     */
    public function cardsInBatch(string $batch): array;
}
