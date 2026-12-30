<?php

declare(strict_types=1);

namespace Phil\PollBundle\Domain\Contract;

use Phil\PollBundle\Domain\Model\Poll;
use Phil\Resource\ResourceReference;

/**
 * Every poll of one creator, for their access and erasure requests. A port of its own, so that an application's
 * `PollRepository` written before it still works.
 */
interface CreatorPolls
{
    /**
     * @return list<Poll> oldest first
     */
    public function createdBy(ResourceReference $creator): array;

    /**
     * Gives the polls to another creator.
     */
    public function reassign(ResourceReference $creator, ResourceReference $replacement): void;
}
