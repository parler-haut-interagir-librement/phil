<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Application\Port;

/**
 * Which service event mirrors which site event, kept by the application.
 */
interface MirroredEvents
{
    public function remoteIdOf(string $siteId): ?string;

    public function remember(string $siteId, string $remoteId): void;

    public function forget(string $siteId): void;
}
