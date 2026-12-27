<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\ValueObject;

/**
 * A remote actor that follows an actor of the site, with where to deliver to it.
 */
final readonly class Follower
{
    public function __construct(
        public Address $actor,
        public Address $inbox,
        public ?Address $sharedInbox = null,
    ) {
    }

    public static function of(RemoteActor $actor): self
    {
        return new self($actor->id, $actor->inbox, $actor->sharedInbox);
    }

    public function deliveryInbox(): Address
    {
        return $this->sharedInbox ?? $this->inbox;
    }
}
