<?php

declare(strict_types=1);

namespace Phil\PageProtection\Tests\Unit\Fixture;

use Phil\ContentAccess\Entitlement\Entitlements;

/**
 * Entitlements that count how often the grants are read.
 */
final class CountingEntitlements implements Entitlements
{
    public int $reads = 0;

    public function __construct(private readonly Entitlements $inner)
    {
    }

    public function grantsOf(string $subject): array
    {
        ++$this->reads;

        return $this->inner->grantsOf($subject);
    }
}
