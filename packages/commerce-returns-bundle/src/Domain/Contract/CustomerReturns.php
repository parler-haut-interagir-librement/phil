<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Domain\Contract;

use Phil\CommerceReturnsBundle\Domain\Model\ReturnRequest;

/**
 * Every return of one customer — those of the orders that name them, and those without a receipt —, for their access
 * and erasure requests.
 */
interface CustomerReturns
{
    /**
     * @return list<ReturnRequest> the first requested first
     */
    public function ofCustomer(string $customer): array;

    /**
     * Clears the notes and the labels of the customer's returns, and keeps those without a receipt, with their lock and
     * their credit notes, under a random pseudonym, in one change. The amounts and the numbers stay, as the accounts
     * need them.
     */
    public function eraseCustomer(string $customer): void;
}
