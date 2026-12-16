<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Contract;

use Phil\ExternalEntitlements\Entitlement;

/**
 * Where the entitlements are kept, so that access is checked locally rather than by asking the platform on every
 * request. One entitlement per source, member and feature: saving replaces the previous one.
 */
interface EntitlementStore
{
    /**
     * @return list<Entitlement> every entitlement of the member, ended ones included
     */
    public function forMember(string $source, string $memberId): array;

    /**
     * @return list<string> the members of the source that hold an entitlement, ended or not
     */
    public function members(string $source): array;

    public function save(Entitlement $entitlement): void;
}
