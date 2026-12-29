<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Application\Contract;

use Phil\CommerceStoredValueBundle\Domain\Model\Instrument;

/**
 * The store credits of one customer, for their access and erasure requests.
 * `Infrastructure\Doctrine\DoctrineStoredValueRepository` is the Doctrine adapter.
 */
interface StoreCreditRecords
{
    /**
     * @return list<Instrument> the store credits of a customer, one per currency, by currency
     */
    public function storeCreditsOf(string $holder): array;

    /**
     * Replaces the customer by a random pseudonym, the same on each of their store credits, and clears what names them
     * in the movements: the notes, and the order numbers `no-receipt:<customer>` of the returns without a receipt. The
     * balances stay. A movement loaded before keeps its old values until it is read again.
     */
    public function eraseHolder(string $holder): void;
}
