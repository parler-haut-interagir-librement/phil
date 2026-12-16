<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Event;

/**
 * Dispatched after the recipient declined an offer, with identifiers only: the transfer and the resource's key (`type:id`).
 */
final readonly class TransferDeclined
{
    public function __construct(
        public string $transfer,
        public string $resource,
    ) {
    }
}
