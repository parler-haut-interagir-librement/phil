<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Application\Contract;

use Override;
use Phil\Availability\Contract\FeedStateStore;
use Phil\Availability\Holidays\FeedState;

/**
 * What was last read of each feed.
 */
interface FeedStates extends FeedStateStore
{
    /**
     * The state of a feed; null when it was never read, or when what is kept is damaged: the feed then starts again.
     */
    #[Override]
    public function load(string $feedId): ?FeedState;

    /**
     * Whether something is kept that cannot be read.
     */
    public function isDamaged(string $feedId): bool;
}
