<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain;

/**
 * Where a release stands: announced and taking pre-orders, locked (no new pre-order, no change), out, or given up.
 */
enum ReleaseState: string
{
    case Announced = 'announced';
    case Locked = 'locked';
    case Released = 'released';
    case Cancelled = 'cancelled';

    /**
     * Whether the release may still come out, be postponed, locked or given up.
     */
    public function isPending(): bool
    {
        return self::Announced === $this || self::Locked === $this;
    }
}
