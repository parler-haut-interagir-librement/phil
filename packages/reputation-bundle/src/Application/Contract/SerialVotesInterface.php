<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application\Contract;

use Phil\ReputationBundle\Application\SerialVote;

/**
 * The serial votes the ledger annulled, for a moderator to look at.
 */
interface SerialVotesInterface
{
    /**
     * @param int<1, 500> $limit
     *
     * @return list<SerialVote> the latest day first
     */
    public function latest(int $limit = 100): array;
}
