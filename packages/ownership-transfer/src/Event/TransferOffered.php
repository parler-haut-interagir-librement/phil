<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Event;

/**
 * Dispatched after an offer was made, with identifiers only: the transfer and the resource's key (`type:id`).
 */
final readonly class TransferOffered
{
    public function __construct(
        public string $transfer,
        public string $resource,
    ) {
    }
}
