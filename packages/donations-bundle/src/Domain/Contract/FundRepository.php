<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Domain\Contract;

use Phil\DonationsBundle\Domain\Fund\Fund;

/**
 * The funds donors may give to. `Application\ConfiguredFunds` reads them from the configuration; an application that
 * edits its funds in an administration aliases this interface to its own store.
 */
interface FundRepository
{
    public function find(string $id): ?Fund;

    /**
     * @return list<Fund>
     */
    public function all(): array;
}
