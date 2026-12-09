<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Application\Contract;

use DateTimeImmutable;
use Phil\CommerceStoredValueBundle\Application\InstrumentBalance;

/**
 * The balances of the instruments as their movements left them at a moment.
 * `Infrastructure\Doctrine\DoctrineStoredValueRepository` is the Doctrine adapter.
 */
interface StoredValueLedger
{
    /**
     * @return list<InstrumentBalance> each instrument whose movements up to `$at`, included, leave a balance other than zero
     */
    public function balancesAt(DateTimeImmutable $at): array;
}
