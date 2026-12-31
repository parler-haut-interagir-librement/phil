<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application;

use Phil\ActivitypubBundle\Application\Delivery\CurrentTexts;
use Phil\ActivitypubBundle\Domain\ActivityType;
use Phil\ActivitypubBundle\Domain\Contract\ActorKeyStore;
use Phil\ActivitypubBundle\Domain\Contract\FollowerStore;
use Phil\ActivitypubBundle\Domain\Contract\FollowingStore;
use Phil\ActivitypubBundle\Domain\Contract\FollowRequestStore;
use Phil\ActivitypubBundle\Domain\Contract\ObjectStore;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;

/**
 * The end of an actor of the site: a member who turns federation off or closes their account. Announce it while
 * LocalActors still returns the actor, whose key signs the deliveries, and erase its data once they have left.
 */
final readonly class Departure
{
    public function __construct(
        private FollowerStore $followers,
        private FollowRequestStore $requests,
        private FollowingStore $following,
        private ObjectStore $objects,
        private ActorKeyStore $keys,
        private Outbox $outbox,
        private ?CurrentTexts $texts = null,
    ) {
    }

    /**
     * Tells the servers of the followers, and of the actors followed, to erase the actor and everything it wrote.
     * What it wrote and still waits in a queue no longer leaves, a group's relay of it included, until erase().
     *
     * @return int how many deliveries were queued
     */
    public function announce(LocalActor $actor): int
    {
        $id = $actor->actor->id;

        // Before the deliveries leave, so that no text waiting since follows them.
        $this->texts?->departed($id);
        $delete = Activity::of(Address::of($id->value.'#delete'), ActivityType::Delete, $id, $id->value, [Activity::PUBLIC]);
        $deliveries = $this->outbox->publish($actor, $delete);

        foreach ($this->following->followedBy($id) as $following) {
            $deliveries += $this->outbox->sendTo($actor, $delete, $following->remote, $following->inbox) ? 1 : 0;
        }

        return $deliveries;
    }

    public function erase(Address $actor): void
    {
        $this->followers->removeAll($actor);
        $this->requests->removeAll($actor);
        $this->following->removeAll($actor);
        $this->objects->removeAll($actor);
        $this->keys->removeAll($actor);
    }
}
