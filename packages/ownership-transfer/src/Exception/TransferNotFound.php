<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Exception;

use RuntimeException;

/**
 * No transfer has this identifier.
 */
final class TransferNotFound extends RuntimeException implements OwnershipTransferExceptionInterface
{
    public static function for(string $transfer): self
    {
        return new self(\sprintf('No transfer "%s" was found.', $transfer));
    }
}
