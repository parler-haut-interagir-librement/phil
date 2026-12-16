<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Exception;

use RuntimeException;

/**
 * The policy refuses the recipient for this resource, for instance because it already holds one of its kind. The
 * policy's reasons stay its own.
 */
final class RecipientRefused extends RuntimeException implements OwnershipTransferExceptionInterface
{
    public static function for(string $member, string $resource): self
    {
        return new self(\sprintf('The member "%s" may not receive "%s".', $member, $resource));
    }
}
