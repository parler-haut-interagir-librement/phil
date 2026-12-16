<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Exception;

use RuntimeException;

/**
 * The resource is already offered to someone: its owner cancels that offer before making another.
 */
final class TransferPending extends RuntimeException implements OwnershipTransferExceptionInterface
{
    public static function for(string $resource): self
    {
        return new self(\sprintf('"%s" is already offered to someone.', $resource));
    }
}
