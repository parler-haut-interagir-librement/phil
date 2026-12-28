<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Application;

use Phil\ActivitypubBundle\Application\Delivery\Delivery;
use Phil\ActivitypubBundle\Application\InstancePolicy;
use Phil\ActivitypubBundle\Application\Outbox;
use Phil\ActivitypubBundle\Domain\ActivityType;
use Phil\ActivitypubBundle\Domain\ActorType;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Follower;
use Phil\ActivitypubBundle\Domain\ValueObject\RemoteActor;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryDeliveryQueue;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryFollowerStore;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * @return iterable<string, array{string}>
     */
    public static function blocked(): iterable
    {
        yield 'the server of the actor' => ['remote.example'];
        yield 'the server of its inbox' => ['relay.example'];
    }

    #[DataProvider('blocked')]
    public function testABlockedServerReceivesNothingWhereverItsInboxIs(string $blocked): void
    {
        $alice = Federation::local();
        $bob = new RemoteActor(Address::of(Federation::REMOTE), ActorType::Person, Address::of('https://relay.example/bob'), Address::of('https://relay.example/inbox'));
        $activity = $this->publication();
        $outbox = $this->outbox(new InstancePolicy([$blocked]));

        self::assertFalse($outbox->send($alice, $activity, $bob));
        self::assertSame(0, $outbox->publish($alice, $activity, [$bob]));

        $this->followers->add($alice->actor->id, Follower::of($bob));

        self::assertSame(0, $outbox->publish($alice, $activity));
        self::assertSame([], $this->queue->deliveries);
    }

    public function testADeliveryNamesTheServersOfTheActorsItIsForOnce(): void
    {
        $alice = Federation::local();
        $inbox = Address::of('https://relay.example/inbox');

        foreach ([Federation::REMOTE, 'https://remote.example/users/carol', 'https://other.example/users/dan', 'https://spam.example/users/eve'] as $actor) {
            $this->followers->add($alice->actor->id, new Follower(Address::of($actor), $inbox));
        }

        $outbox = $this->outbox(new InstancePolicy(['spam.example']));

        self::assertSame(1, $outbox->publish($alice, $this->publication()));
        self::assertSame(['remote.example', 'other.example'], $this->queue->deliveries[0]->servers);

        self::assertTrue($outbox->send($alice, $this->publication(), Federation::remote()));
        self::assertSame(['remote.example'], $this->queue->deliveries[1]->servers);
    }

    private function publication(): Activity
    {
        return Activity::of(Address::of('https://example.com/a/1'), ActivityType::Create, Address::of(Federation::LOCAL), 'https://example.com/posts/1');
    }

    private function outbox(InstancePolicy $policy = new InstancePolicy()): Outbox
    {
        return new Outbox($this->followers, $this->queue, $policy);
    }
}
