<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Fixtures;

use Phil\ActivitypubBundle\Application\Contract\LocalActors;
use Phil\ActivitypubBundle\Application\Contract\RemoteActors;
use Phil\ActivitypubBundle\Application\Delivery\Delivery;
use Phil\ActivitypubBundle\Application\Delivery\CurrentTexts;
use Phil\ActivitypubBundle\Application\Departure;
use Phil\ActivitypubBundle\Application\Followers;
use Phil\ActivitypubBundle\Application\Follows;
use Phil\ActivitypubBundle\Application\Inbox;
use Phil\ActivitypubBundle\Application\InstancePolicy;
use Phil\ActivitypubBundle\Application\Keys\KeyRing;
use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Application\Outbox;
use Phil\ActivitypubBundle\Application\Publisher;
use Phil\ActivitypubBundle\Application\Signature\HttpSignatureVerifier;
use Phil\ActivitypubBundle\Domain\ActorType;
use Phil\ActivitypubBundle\Domain\ValueObject\Actor;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Follower;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryDeliveryQueue;
use Symfony\Component\Clock\MockClock;

/**
 * A site whose stores, queue and events are kept in memory, `spam.example` being blocked.
 */
final class Site
{
    public readonly Stores $stores;

    public readonly InMemoryDeliveryQueue $queue;

    public readonly Dispatcher $dispatcher;

    public readonly MockClock $clock;

    public readonly InstancePolicy $policy;

    public readonly Outbox $outbox;

    public readonly Followers $followers;

    public readonly Follows $follows;

    public readonly Publisher $publisher;

    public readonly KeyRing $keys;

    public readonly CurrentTexts $texts;

    public readonly Departure $departure;

    public function __construct()
    {
        $this->stores = Stores::inMemory();
        $this->queue = new InMemoryDeliveryQueue();
        $this->dispatcher = new Dispatcher();
        $this->clock = new MockClock(Federation::at());
        $this->policy = new InstancePolicy(['spam.example']);
        $this->outbox = new Outbox($this->stores->followers, $this->queue, $this->policy);
        $this->followers = new Followers($this->stores->followers, $this->stores->requests, $this->outbox, $this->dispatcher, $this->clock);
        $this->follows = new Follows($this->stores->following, $this->outbox);
        $this->publisher = new Publisher($this->stores->objects, $this->outbox, $this->clock);
        $this->keys = new KeyRing($this->stores->keys);
        $this->texts = new CurrentTexts($this->stores->objects, $this->clock);
        $this->departure = new Departure($this->stores->followers, $this->stores->requests, $this->stores->following, $this->stores->objects, $this->stores->keys, $this->outbox, $this->texts);
    }

    public function inbox(RemoteActors $remotes, ?LocalActors $actors = null): Inbox
    {
        return new Inbox(
            new HttpSignatureVerifier($remotes, $this->stores->seen, $this->clock),
            $this->policy,
            $actors ?? new Actors(Federation::local()),
            $this->followers,
            $this->follows,
            $this->dispatcher,
            $this->texts,
        );
    }

    /**
     * An actor of the site of another type, or that approves its followers by hand.
     */
    public static function actor(ActorType $type = ActorType::Person, bool $approves = false, string $id = Federation::LOCAL): LocalActor
    {
        [$private, $public] = Federation::keys($id);

        return new LocalActor(Actor::at(Address::of($id), $type, 'alice', 'Alice', $public, manuallyApprovesFollowers: $approves), $private);
    }

    public function followedBy(string ...$ids): void
    {
        foreach ($ids as $id) {
            $this->stores->followers->add(Address::of(Federation::LOCAL), Follower::of(Federation::remote($id)));
        }
    }

    /**
     * What was sent: the inbox, then the activity.
     *
     * @return list<array{string, array<array-key, mixed>}>
     */
    public function sent(): array
    {
        return array_map(static function (Delivery $delivery): array {
            $activity = json_decode($delivery->body, true, flags: \JSON_THROW_ON_ERROR);
            \assert(\is_array($activity));

            return [$delivery->inbox->value, $activity];
        }, $this->queue->deliveries);
    }

    /**
     * @return list<string>
     */
    public function inboxes(): array
    {
        return array_column($this->sent(), 0);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function lastActivity(): array
    {
        $sent = $this->sent();

        return [] === $sent ? [] : $sent[array_key_last($sent)][1];
    }
}
