<?php

declare(strict_types=1);

namespace Phil\CommerceSyndicationBundle\Domain\Repository;

use Phil\CommerceBundle\Domain\Exception\LockLost;
use Phil\CommerceSyndicationBundle\Domain\Model\PartnerReturn;

interface PartnerReturnRepository
{
    public function findReturn(string $partner, string $returnNumber): ?PartnerReturn;

    public function addReturn(PartnerReturn $return): void;

    /**
     * @return list<PartnerReturn> the returns of the order with the partner, oldest first
     */
    public function returnsOf(string $partner, string $orderNumber): array;

    /**
     * Locks the order with the partner against any other return until the transaction ends, then reads its returns as
     * committed: of two returns of the same order admitted at once, the second sees the first. It is called inside a
     * transaction, which also records the return.
     *
     * @return list<PartnerReturn> the returns of the order with the partner, oldest first
     *
     * @throws LockLost when the lock is lost to another transaction: the operation is to be run again in a new one
     */
    public function lockReturnsOf(string $partner, string $orderNumber): array;
}
