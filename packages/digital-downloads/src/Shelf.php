<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads;

/**
 * What a buyer's download page shows: every purchase delivered to their address and not revoked, newest first.
 */
final readonly class Shelf
{
    /**
     * @param list<Holding> $holdings
     */
    public function __construct(
        public string $email,
        public array $holdings,
    ) {
    }
}
