<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application;

use Phil\ActivitypubBundle\Application\Event\FollowRequested;
use Phil\ActivitypubBundle\Domain\ActivityType;
use Phil\ActivitypubBundle\Domain\Contract\FollowerStore;
use Phil\ActivitypubBundle\Domain\Contract\FollowRequestStore;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Follower;
use Phil\ActivitypubBundle\Domain\ValueObject\FollowRequest;
use Phil\ActivitypubBundle\Domain\ValueObject\RemoteActor;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The followers of the actors of the site: a Follow is accepted at once or, for an actor that approves its followers by
 * hand, held until the actor accepts or rejects it.
 */
final readonly class Followers
{
    public function __construct(
        private FollowerStore $followers,
        private FollowRequestStore $requests,
        private Outbox $outbox,
        private EventDispatcherInterface $dispatcher,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Receives a Follow. One already accepted is accepted again: its server may have lost the first answer.
     */
    public function receive(LocalActor $followed, Activity $follow, RemoteActor $sender): InboxOutcome
    {
        $local = $followed->actor->id;

        if ($followed->actor->manuallyApprovesFollowers && !$this->followers->has($local, $sender->id)) {
            $request = new FollowRequest($follow->id, Follower::of($sender), $this->clock->now());
            $this->requests->hold($local, $request);
            $this->dispatcher->dispatch(new FollowRequested($followed, $request));

            return InboxOutcome::Held;
        }

        $this->followers->add($local, Follower::of($sender));
        // One may still wait from the time the actor approved its followers by hand.
        $this->requests->remove($local, $sender->id);
        $this->outbox->accept($followed, $follow, $sender);

        return InboxOutcome::Followed;
    }

    /**
     * The undoing of a Follow by its author, whether it was accepted or still waited.
     */
    public function leave(LocalActor $followed, Address $follower): void
    {
        $this->followers->remove($followed->actor->id, $follower);
        $this->requests->remove($followed->actor->id, $follower);
    }

    /**
     * @param int $limit brought back between 1 and 1000
     *
     * @return list<FollowRequest> the oldest first
     */
    public function pending(LocalActor $followed, int $limit = 100): array
    {
        return $this->requests->pending($followed->actor->id, max(1, min(1000, $limit)));
    }

    /**
     * @return bool false when nothing waits from this actor
     */
    public function accept(LocalActor $followed, Address $follower): bool
    {
        $request = $this->requests->find($followed->actor->id, $follower);

        if (!$request instanceof FollowRequest) {
            return false;
        }

        $this->followers->add($followed->actor->id, $request->follower);
        $this->requests->remove($followed->actor->id, $follower);
        $this->answer($followed, ActivityType::Accept, $request);

        return true;
    }

    /**
     * @return bool false when nothing waits from this actor
     */
    public function reject(LocalActor $followed, Address $follower): bool
    {
        $request = $this->requests->find($followed->actor->id, $follower);

        if (!$request instanceof FollowRequest) {
            return false;
        }

        $this->requests->remove($followed->actor->id, $follower);
        $this->answer($followed, ActivityType::Reject, $request);

        return true;
    }

    /**
     * Forgets an actor of another server that is gone.
     */
    public function forget(Address $follower): void
    {
        $this->followers->removeFollower($follower);
        $this->requests->removeFollower($follower);
    }

    private function answer(LocalActor $followed, ActivityType $answer, FollowRequest $request): void
    {
        $local = $followed->actor->id;
        $follow = Activity::of($request->follow, ActivityType::Follow, $request->follower->actor, $local->value);
        $id = Address::of($local->value.'#'.strtolower($answer->value).'s/'.hash('sha256', $request->follow->value));
        $this->outbox->sendTo($followed, Activity::of($id, $answer, $local, $follow->toJsonLd(), [$request->follower->actor->value]), $request->follower->actor, $request->follower->inbox);
    }
}
