<?php

declare(strict_types=1);

namespace Phil\CommerceReportsBundle\Application\Contract;

use Phil\CommerceReportsBundle\Domain\ValueObject\AddedProduct;
use Phil\ReportingBundle\Domain\ValueObject\Period;

/**
 * The SKUs the catalogue created. The catalogue does not date its records: an application aliases this port to its own
 * service; without one, the report of the products added is empty.
 */
interface AddedProducts
{
    /**
     * The SKUs created in the period, its start included and its end excluded, in the order they were created. Yield
     * them as they are read.
     *
     * @return iterable<AddedProduct>
     */
    public function between(Period $period): iterable;
}
