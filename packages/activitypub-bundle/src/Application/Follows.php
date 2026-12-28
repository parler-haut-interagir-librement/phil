<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application;

use Phil\ActivitypubBundle\Domain\ActivityType;
use Phil\ActivitypubBundle\Domain\Contract\FollowingStore;
use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Following;
use Phil\ActivitypubBundle\Domain\ValueObject\RemoteActor;

/**
 * The actors of other servers that the actors of the site follow.
 */
final readonly class Follows
{
    public function __construct(
        private FollowingStore $following,
        private Outbox $outbox,
    ) {
    }

    /**
     * Asks to follow the actor, or asks again while it has not answered: the follow counts once it accepted.
     */
    public function follow(LocalActor $follower, RemoteActor $followed): Following
    {
        $known = $this->following->find($follower->actor->id, $followed->id);

        if ($known instanceof Following && $known->accepted) {
            return $known;
        }

        $following = new Following(
            $known instanceof Following ? $known->follow : Address::of($follower->actor->id->value.'#follows/'.sodium_bin2hex(random_bytes(16))),
            $follower->actor->id,
            $followed->id,
            $followed->inbox,
        );
        // Kept first: with an immediate delivery, the answer may arrive before the sending returns.
        $this->following->save($following);
        $this->outbox->sendTo($follower, $this->activity($following), $following->remote, $following->inbox);

        return $following;
    }

    /**
     * @return bool false when the actor was not followed
     */
    public function unfollow(LocalActor $follower, Address $followed): bool
    {
        $following = $this->following->find($follower->actor->id, $followed);

        if (!$following instanceof Following) {
            return false;
        }

        $this->following->remove($following->local, $following->remote);
        $id = Address::of($following->follow->value.'/undo');
        $this->outbox->sendTo($follower, Activity::of($id, ActivityType::Undo, $following->local, $this->activity($following)->toJsonLd(), [$followed->value]), $following->remote, $following->inbox);

        return true;
    }

    /**
     * @return list<Following> accepted or not
     */
    public function of(LocalActor $follower): array
    {
        return $this->following->followedBy($follower->actor->id);
    }

    /**
     * Records the Accept or the Reject of a Follow of the site. Only the actor that was asked can answer.
     */
    public function answered(Activity $answer, RemoteActor $sender): void
    {
        try {
            $following = $this->following->byFollow(Address::of($answer->objectId() ?? '', 'object'));
        } catch (InvalidDocument) {
            return;
        }

        if (!$following instanceof Following || !$following->remote->equals($sender->id)) {
            return;
        }

        if (ActivityType::Accept === $answer->type) {
            $this->following->save($following->accept());
        } else {
            $this->following->remove($following->local, $following->remote);
        }
    }

    /**
     * Forgets an actor of another server that is gone.
     */
    public function forget(Address $followed): void
    {
        $this->following->removeRemote($followed);
    }

    private function activity(Following $following): Activity
    {
        return Activity::of($following->follow, ActivityType::Follow, $following->local, $following->remote->value, [$following->remote->value]);
    }
}
