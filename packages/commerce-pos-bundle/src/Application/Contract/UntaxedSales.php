<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Application\Contract;

use Phil\CommercePosBundle\Application\UntaxedSale;

interface UntaxedSales
{
    /**
     * @param string|null $after the id of the last sale of the page before
     *
     * @return list<UntaxedSale> the offline sales imported without a tax zone, by id
     */
    public function importedWithoutTax(?string $after, int $limit): array;
}
