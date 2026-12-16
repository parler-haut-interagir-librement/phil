<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Exception;

use RuntimeException;

/**
 * The recipient already has as many offers waiting for its answer as the library keeps.
 */
final class OfferLimitReached extends RuntimeException implements OwnershipTransferExceptionInterface
{
    public static function for(string $member, int $limit): self
    {
        return new self(\sprintf('The member "%s" already has %d offers waiting for an answer.', $member, $limit));
    }
}
