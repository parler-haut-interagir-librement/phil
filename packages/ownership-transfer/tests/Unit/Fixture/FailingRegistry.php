<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Tests\Unit\Fixture;

use Phil\OwnershipTransfer\Contract\OwnerRegistryInterface;
use Phil\OwnershipTransfer\ResourceRef;
use RuntimeException;

/**
 * An owner registry whose every resource belongs to `ana` and that fails to move any, as a database that refuses the
 * write.
 */
final class FailingRegistry implements OwnerRegistryInterface
{
    public function ownerOf(ResourceRef $resource): string
    {
        return 'ana';
    }

    public function transfer(ResourceRef $resource, ?string $from, string $to, ?string $keptRole): void
    {
        throw new RuntimeException('The write was refused.');
    }
}
