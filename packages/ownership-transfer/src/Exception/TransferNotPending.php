<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Exception;

use RuntimeException;

/**
 * The offer no longer waits for an answer: it was accepted, declined, cancelled or replaced by a forced transfer, it
 * expired, or the one who made it no longer owns the resource.
 */
final class TransferNotPending extends RuntimeException implements OwnershipTransferExceptionInterface
{
    public static function for(string $transfer): self
    {
        return new self(\sprintf('The transfer "%s" no longer waits for an answer.', $transfer));
    }
}
