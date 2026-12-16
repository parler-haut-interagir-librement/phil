<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Event;

/**
 * Dispatched after the resource changed hands, with identifiers only: the transfer, the resource's key (`type:id`), and
 * whether an administrator forced it rather than the recipient accepting an offer. A listener tells the former owner,
 * redirects the resource's old addresses or writes the audit trail; it reads the rest from the transfer.
 */
final readonly class OwnershipTransferred
{
    public function __construct(
        public string $transfer,
        public string $resource,
        public bool $forced,
    ) {
    }
}
