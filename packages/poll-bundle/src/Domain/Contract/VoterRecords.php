<?php

declare(strict_types=1);

namespace Phil\PollBundle\Domain\Contract;

use Phil\PollBundle\Domain\Model\Vote;
use Phil\Resource\ResourceReference;

/**
 * Every ballot and participation of one voter, for their access and erasure requests. A port of its own, so that an
 * application's `VoteRepository` written before it still works.
 */
interface VoterRecords
{
    /**
     * The named ballots of a voter, by poll.
     *
     * @return list<Vote>
     */
    public function votesOf(ResourceReference $voter): array;

    /**
     * The anonymous polls a voter is recorded as having cast a ballot in, by identifier.
     *
     * @return list<string>
     */
    public function participationsOf(ResourceReference $voter): array;

    /**
     * Takes the voter off their named ballots, which still count, and deletes their participations, in one change.
     */
    public function forgetVoter(ResourceReference $voter): void;
}
