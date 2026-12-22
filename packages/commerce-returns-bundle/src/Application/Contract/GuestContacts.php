<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Application\Contract;

/**
 * Tells the email address a guest gave for an order, for a return asked without an account: the core keeps no
 * address, the application's checkout does, and implements this contract.
 */
interface GuestContacts
{
    /**
     * The email address given at checkout for the order; `null` when the order is unknown or none was given. Asked again
     * at each use of a link, which closes once the address changes.
     */
    public function emailOf(string $orderNumber): ?string;
}
