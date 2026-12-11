<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Application\Port;

use DateTimeImmutable;

/**
 * Where a member's linked-role values come from, implemented by the application: its trust levels, memberships or
 * badges, which this package never depends on.
 */
interface MemberMetadata
{
    /**
     * @return array<string, bool|int|DateTimeImmutable|null> by metadata key; null when the member has no value
     */
    public function valuesFor(string $memberId): array;
}
