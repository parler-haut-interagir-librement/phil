<?php

declare(strict_types=1);

namespace Phil\ErrorTrackingBundle\Application\Contract;

/**
 * Whether what the store writes now depends on a transaction the application opened, and goes away if it rolls back.
 */
interface OpenTransaction
{
    public function isOpen(): bool;
}
