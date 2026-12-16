<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Event;

/**
 * Dispatched after an offer expired without an answer, with identifiers only: the transfer and the resource's key (`type:id`).
 */
final readonly class TransferExpired
{
    public function __construct(
        public string $transfer,
        public string $resource,
    ) {
    }
}
