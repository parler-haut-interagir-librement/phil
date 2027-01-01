<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Exception;

use RuntimeException;

/**
 * The policy no longer lets the former owner keep the role the offer promised. The one who made the offer cancels it
 * and makes another.
 */
final class RoleRefused extends RuntimeException implements OwnershipTransferExceptionInterface
{
    public static function for(string $role, string $resource): self
    {
        return new self(\sprintf('The former owner may no longer keep the role "%s" on "%s".', $role, $resource));
    }
}
