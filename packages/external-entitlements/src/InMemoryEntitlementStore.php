<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements;

use Override;
use Phil\ExternalEntitlements\Contract\EntitlementStore;

/**
 * A store for tests and for a script that reconciles once and exits.
 */
final class InMemoryEntitlementStore implements EntitlementStore
{
    /** @var array<string, array<string, array<string, Entitlement>>> by source, member and feature */
    private array $entitlements = [];

    #[Override]
    public function forMember(string $source, string $memberId): array
    {
        return array_values($this->entitlements[$source][$memberId] ?? []);
    }

    #[Override]
    public function members(string $source): array
    {
        return array_map(strval(...), array_keys($this->entitlements[$source] ?? []));
    }

    #[Override]
    public function save(Entitlement $entitlement): void
    {
        $this->entitlements[$entitlement->source][$entitlement->memberId][$entitlement->feature] = $entitlement;
    }
}
