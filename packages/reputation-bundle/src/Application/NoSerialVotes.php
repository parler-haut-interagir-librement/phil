<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application;

use Override;
use Phil\ReputationBundle\Application\Contract\SerialVotesInterface;

/**
 * No list of serial votes: the memory store keeps none.
 */
final readonly class NoSerialVotes implements SerialVotesInterface
{
    #[Override]
    public function latest(int $limit = 100): array
    {
        return [];
    }
}
