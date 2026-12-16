<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Exception;

use RuntimeException;

/**
 * The member does not own the resource, so it may not offer it.
 */
final class NotOwner extends RuntimeException implements OwnershipTransferExceptionInterface
{
    public static function of(string $member, string $resource): self
    {
        return new self(\sprintf('The member "%s" does not own "%s".', $member, $resource));
    }
}
