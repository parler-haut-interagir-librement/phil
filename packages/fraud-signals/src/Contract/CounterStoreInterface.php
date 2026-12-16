<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Contract;

/**
 * Where the velocity signals count submissions, by keyed digest. An application that runs several servers or workers
 * implements it on a shared store (Redis, a cache pool, a table), with an atomic increment.
 */
interface CounterStoreInterface
{
    /**
     * Counts one more submission under the key and gives the count of the current window, this one included. A window
     * opens at the first submission under a key and lasts its seconds; the next submission after it opens a new one.
     *
     * @param string $key           a keyed digest, never the fact itself
     * @param int    $windowSeconds the length of the window, from 1 second to 30 days
     */
    public function hit(string $key, int $windowSeconds): int;
}
