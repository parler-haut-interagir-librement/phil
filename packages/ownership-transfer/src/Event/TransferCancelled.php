<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Event;

/**
 * Dispatched after an offer was cancelled, by the one who made it or by the library when the resource changed hands
 * another way, with identifiers only: the transfer and the resource's key (`type:id`).
 */
final readonly class TransferCancelled
{
    public function __construct(
        public string $transfer,
        public string $resource,
    ) {
    }
}
