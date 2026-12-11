<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Domain\Server;

/**
 * What the site shows of the server, rendered on the site itself: no script of the service, no tracking.
 */
final readonly class ServerWidget
{
    /**
     * @param string|null $inviteUrl null when the server publishes no invitation
     */
    public function __construct(
        public string $name,
        public int $presenceCount,
        public ?string $inviteUrl,
    ) {
    }
}
