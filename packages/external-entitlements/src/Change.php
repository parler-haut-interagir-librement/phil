<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements;

/**
 * One entitlement the ledger saved, with the one it replaced: what an application announces to the member or logs.
 */
final readonly class Change
{
    public function __construct(
        public ChangeKind $kind,
        public Entitlement $after,
        public ?Entitlement $before = null,
    ) {
    }
}
