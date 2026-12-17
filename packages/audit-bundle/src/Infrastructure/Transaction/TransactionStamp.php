<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Infrastructure\Transaction;

use Symfony\Component\Messenger\Stamp\StampInterface;

/**
 * The unit of work that sent a message, carried to the worker that handles it: the events of the handling name the
 * request, the command or the message that sent it, rather than a unit of their own.
 */
final readonly class TransactionStamp implements StampInterface
{
    public function __construct(
        public string $transactionId,
    ) {
    }
}
