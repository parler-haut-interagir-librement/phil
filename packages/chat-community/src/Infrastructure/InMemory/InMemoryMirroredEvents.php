<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Infrastructure\InMemory;

use Phil\ChatCommunity\Application\Port\MirroredEvents;

/**
 * For tests: a store that forgets on restart would mirror every event a second time.
 */
final class InMemoryMirroredEvents implements MirroredEvents
{
    /** @var array<string, string> */
    private array $remoteIds = [];

    public function remoteIdOf(string $siteId): ?string
    {
        return $this->remoteIds[$siteId] ?? null;
    }

    public function remember(string $siteId, string $remoteId): void
    {
        $this->remoteIds[$siteId] = $remoteId;
    }

    public function forget(string $siteId): void
    {
        unset($this->remoteIds[$siteId]);
    }
}
