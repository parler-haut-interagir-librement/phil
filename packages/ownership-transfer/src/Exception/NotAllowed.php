<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Exception;

use RuntimeException;

/**
 * The member may not do this: only the recipient accepts or declines an offer, only the one who made it cancels it,
 * and only those the policy allows force a transfer. The policy's reasons stay its own.
 */
final class NotAllowed extends RuntimeException implements OwnershipTransferExceptionInterface
{
    public static function for(string $member): self
    {
        return new self(\sprintf('The member "%s" may not do this.', $member));
    }
}
