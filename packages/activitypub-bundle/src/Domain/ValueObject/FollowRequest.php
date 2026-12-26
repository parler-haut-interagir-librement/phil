<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\ValueObject;

use DateTimeImmutable;

/**
 * A Follow that waits for the followed actor to accept it, since that actor approves its followers by hand.
 */
final readonly class FollowRequest
{
    /**
     * @param Address $follow the id of the Follow, which its answer names
     */
    public function __construct(
        public Address $follow,
        public Follower $follower,
        public DateTimeImmutable $askedAt,
    ) {
    }
}
