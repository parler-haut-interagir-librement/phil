<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application;

use Phil\ActivitypubBundle\Application\Contract\DeliveryQueue;
use Phil\ActivitypubBundle\Application\Delivery\Delivery;
use Phil\ActivitypubBundle\Domain\ActivityType;
use Phil\ActivitypubBundle\Domain\Contract\FollowerStore;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Follower;
use Phil\ActivitypubBundle\Domain\ValueObject\RemoteActor;

/**
 * Sends the activities of the actors of the site, through the delivery queue.
 */
final readonly class Outbox
{
    public function __construct(
        private FollowerStore $followers,
        private DeliveryQueue $queue,
        private InstancePolicy $policy = new InstancePolicy(),
    ) {
    }

    /**
     * Delivers the activity to every follower of the actor, once per server that has a shared inbox, and to the other
     * actors given. A server the site no longer federates with receives nothing, neither for its inboxes nor for its
     * actors.
     *
     * @param list<RemoteActor> $others the actors that receive it without following, those it mentions or answers
     *
     * @return int how many deliveries were queued
     */
    public function publish(LocalActor $author, Activity $activity, array $others = []): int
    {
        $recipients = [
            ...array_map(static fn (Follower $follower): array => [$follower->actor, $follower->deliveryInbox()], $this->followers->followersOf($author->actor->id)),
            ...array_map(static fn (RemoteActor $other): array => [$other->id, $other->deliveryInbox()], $others),
        ];
        $inboxes = [];
        $servers = [];

        foreach ($recipients as [$recipient, $inbox]) {
            if ($this->policy->allows($recipient->host) && $this->policy->allows($inbox->host)) {
                $inboxes[$inbox->value] = $inbox;
                $servers[$inbox->value][$recipient->host] = $recipient->host;
            }
        }

        foreach ($inboxes as $key => $inbox) {
            $this->queue->enqueue($this->delivery($author, $activity, $inbox, array_values($servers[$key])));
        }

        return \count($inboxes);
    }

    /**
     * Delivers the activity to one actor, at its own inbox.
     *
     * @return bool false when its server is not federated with
     */
    public function send(LocalActor $author, Activity $activity, RemoteActor $recipient): bool
    {
        return $this->sendTo($author, $activity, $recipient->id, $recipient->inbox);
    }

    /**
     * Delivers the activity to one actor, of which only the address and the inbox are kept.
     *
     * @return bool false when its server is not federated with
     */
    public function sendTo(LocalActor $author, Activity $activity, Address $recipient, Address $inbox): bool
    {
        if (!$this->policy->allows($recipient->host) || !$this->policy->allows($inbox->host)) {
            return false;
        }

        $this->queue->enqueue($this->delivery($author, $activity, $inbox, [$recipient->host]));

        return true;
    }

    /**
     * Answers a Follow with the Accept that tells the follower's server it now follows.
     */
    public function accept(LocalActor $followed, Activity $follow, RemoteActor $follower): void
    {
        $id = Address::of($followed->actor->id->value.'#accepts/'.hash('sha256', $follow->id->value));

        $this->send($followed, Activity::of($id, ActivityType::Accept, $followed->actor->id, $follow->toJsonLd(), [$follower->id->value]), $follower);
    }

    /**
     * @param non-empty-list<string> $servers
     */
    private function delivery(LocalActor $author, Activity $activity, Address $inbox, array $servers): Delivery
    {
        return new Delivery($inbox, $author->actor->id, json_encode($activity->toJsonLd(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE), $servers);
    }
}
