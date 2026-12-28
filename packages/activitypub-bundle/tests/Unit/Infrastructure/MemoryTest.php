<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Infrastructure;

use Phil\ActivitypubBundle\Application\Delivery\Deliverer;
use Phil\ActivitypubBundle\Application\Delivery\Delivery;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Follower;
use Phil\ActivitypubBundle\Infrastructure\Delivery\ImmediateDeliveryQueue;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryDeliveryQueue;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryFollowerStore;
use Phil\ActivitypubBundle\Tests\Fixtures\Actors;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use Phil\ActivitypubBundle\Tests\Fixtures\RecordingTransport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryFollowerStore::class)]
#[CoversClass(InMemoryDeliveryQueue::class)]
#[CoversClass(ImmediateDeliveryQueue::class)]
final class MemoryTest extends TestCase
{
    public function testFollowersAreKeptByActor(): void
    {
        $store = new InMemoryFollowerStore();
        $alice = Address::of(Federation::LOCAL);
        $bob = Follower::of(Federation::remote());
        $store->add($alice, $bob);
        $store->add($alice, Follower::of(Federation::remote(sharedInbox: false)));
        $store->add($alice, Follower::of(Federation::remote('https://remote.example/users/carol')));

        self::assertSame([], $store->followersOf(Address::of('https://example.com/actors/other')));
        self::assertCount(2, $store->followersOf($alice));
        self::assertNull($store->followersOf($alice)[0]->sharedInbox);

        $store->remove($alice, $bob->actor);
        self::assertSame(['https://remote.example/users/carol'], array_map(static fn (Follower $follower): string => $follower->actor->value, $store->followersOf($alice)));

        $store->reset();
        self::assertSame([], $store->followersOf($alice));
    }

    public function testDeliveriesAreKeptUntilReset(): void
    {
        $queue = new InMemoryDeliveryQueue();
        $delivery = new Delivery(Address::of('https://remote.example/inbox'), Address::of(Federation::LOCAL), '{}', ['remote.example']);
        $queue->enqueue($delivery);

        self::assertSame([$delivery], $queue->deliveries);

        $queue->reset();
        self::assertSame([], $queue->deliveries);
    }

    public function testAnImmediateQueueDeliversAtOnce(): void
    {
        $transport = new RecordingTransport();
        $queue = new ImmediateDeliveryQueue(new Deliverer(new Actors(Federation::local()), Federation::knock(), $transport));

        $queue->enqueue(new Delivery(Address::of('https://remote.example/inbox'), Address::of(Federation::LOCAL), '{}', ['remote.example']));

        self::assertCount(1, $transport->posts);
    }
}
