<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Infrastructure\Messenger;

use Phil\OwnershipTransfer\OwnershipTransfers;

/**
 * Ends the offers whose time ran out, when the schedule says so: each sends `TransferExpired`, so that the application
 * tells the owner its offer went unanswered.
 */
final readonly class ExpireOffersHandler
{
    public function __construct(
        private OwnershipTransfers $transfers,
    ) {
    }

    /**
     * @return int how many offers expired
     */
    public function __invoke(): int
    {
        return $this->transfers->expire();
    }
}
