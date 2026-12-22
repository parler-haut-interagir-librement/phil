<?php

declare(strict_types=1);

namespace Phil\LinkChecker\Contract;

/**
 * Bounds the pace of the requests to each host: `wait()` returns when a request to the host may be sent, sleeping until
 * then if it must; `postpone()` holds the next request to a host back, when the host asked for it with `Retry-After`.
 * `IntervalThrottle` keeps the pace in memory, for one process.
 */
interface HostThrottle
{
    public function wait(string $host): void;

    public function postpone(string $host, float $seconds): void;
}
