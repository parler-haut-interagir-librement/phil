<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Infrastructure\Messenger;

use Phil\UserBlocks\UserBlocks;

/**
 * Removes the measures and keyword filters that ended, when the schedule says so.
 */
final readonly class PurgeExpiredRestrictionsHandler
{
    public function __construct(
        private UserBlocks $userBlocks,
    ) {
    }

    /**
     * @return int how many measures and filters were removed
     */
    public function __invoke(): int
    {
        return $this->userBlocks->purgeExpired();
    }
}
