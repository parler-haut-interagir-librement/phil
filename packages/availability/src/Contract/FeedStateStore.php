<?php

declare(strict_types=1);

namespace Phil\Availability\Contract;

use Phil\Availability\Holidays\FeedState;

/**
 * Where the application keeps what was last read of each feed.
 */
interface FeedStateStore
{
    public function load(string $feedId): ?FeedState;

    public function save(FeedState $state): void;
}
