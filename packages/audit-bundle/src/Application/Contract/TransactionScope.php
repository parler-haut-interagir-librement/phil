<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Application\Contract;

/**
 * The unit of work the current events belong to — a request, a message, a command —, so that the rows it records can
 * be read together.
 */
interface TransactionScope
{
    /**
     * @return string|null an opaque identifier, the same for every event of the unit of work; `null` outside one
     */
    public function current(): ?string;
}
