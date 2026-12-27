<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Application;

use Phil\ActivitypubBundle\Application\Delivery\Delivery;
use Phil\ActivitypubBundle\Application\Outbox;
use Phil\ActivitypubBundle\Domain\ActivityType;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Follower;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryDeliveryQueue;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryFollowerStore;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Outbox::class)]
#[CoversClass(Delivery::class)]
final class OutboxTest extends TestCase
{
    private InMemoryFollowerStore $followers;

    private InMemoryDeliveryQueue $queue;

    protected function setUp(): void
    {
        $this->followers = new InMemoryFollowerStore();
        $this->queue = new InMemoryDeliveryQueue();
    }

    public function testAPublicationGoesOnceToEachSharedInbox(): void
    {
        $alice = Federation::local();
        $this->followers->add($alice->actor->id, Follower::of(Federation::remote()));
        $this->followers->add($alice->actor->id, Follower::of(Federation::remote('https://remote.example/users/carol')));
        $this->followers->add($alice->actor->id, Follower::of(Federation::remote('https://other.example/users/dan', sharedInbox: false)));

        $activity = Activity::of(Address::of('https://example.com/a/1'), ActivityType::Create, $alice->actor->id, ['type' => 'Note', 'content' => 'Café'], [Activity::PUBLIC]);

        self::assertSame(2, $this->outbox()->publish($alice, $activity));
        self::assertSame(['https://remote.example/inbox', 'https://other.example/users/dan/inbox'], array_map(static fn (Delivery $delivery): string => $delivery->inbox->value, $this->queue->deliveries));
        self::assertSame(Federation::LOCAL, $this->queue->deliveries[0]->actor->value);
        self::assertSame('{"@context":"https://www.w3.org/ns/activitystreams","id":"https://example.com/a/1","type":"Create","actor":"https://example.com/actors/alice","object":{"type":"Note","content":"Café"},"to":["https://www.w3.org/ns/activitystreams#Public"]}', $this->queue->deliveries[0]->body);
    }

    public function testAnActorWithoutFollowersDeliversNothing(): void
    {
        $alice = Federation::local();

        self::assertSame(0, $this->outbox()->publish($alice, Activity::of(Address::of('https://example.com/a/1'), ActivityType::Delete, $alice->actor->id, 'https://example.com/posts/1')));
        self::assertSame([], $this->queue->deliveries);
    }

    public function testAFollowIsAcceptedAtTheFollowersOwnInbox(): void
    {
        $alice = Federation::local();
        $follow = Activity::fromArray(['id' => 'https://remote.example/follows/1', 'type' => 'Follow', 'actor' => Federation::REMOTE, 'object' => Federation::LOCAL]);

        $this->outbox()->accept($alice, $follow, Federation::remote());

        self::assertCount(1, $this->queue->deliveries);
        $delivery = $this->queue->deliveries[0];
        self::assertSame(Federation::REMOTE.'/inbox', $delivery->inbox->value);
        self::assertSame([
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => Federation::LOCAL.'#accepts/'.hash('sha256', 'https://remote.example/follows/1'),
            'type' => 'Accept',
            'actor' => Federation::LOCAL,
            'object' => $follow->toJsonLd(),
            'to' => [Federation::REMOTE],
        ], json_decode($delivery->body, true));
    }

    public function testAnActivityIsSentToOneActorAtItsOwnInbox(): void
    {
        $alice = Federation::local();

        $this->outbox()->send($alice, Activity::of(Address::of('https://example.com/a/2'), ActivityType::Create, $alice->actor->id, 'https://example.com/posts/2'), Federation::remote());

        self::assertSame([Federation::REMOTE.'/inbox'], array_map(static fn (Delivery $delivery): string => $delivery->inbox->value, $this->queue->deliveries));
    }

    private function outbox(): Outbox
    {
        return new Outbox($this->followers, $this->queue);
    }
}
