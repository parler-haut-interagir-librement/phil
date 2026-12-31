<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Application;

use Phil\ActivitypubBundle\Application\Contract\RemoteActors;
use Phil\ActivitypubBundle\Application\Event\ActivityReceived;
use Phil\ActivitypubBundle\Application\Event\RemoteActorGone;
use Phil\ActivitypubBundle\Application\Followers;
use Phil\ActivitypubBundle\Application\Follows;
use Phil\ActivitypubBundle\Application\GroupRelay;
use Phil\ActivitypubBundle\Application\InboundRequest;
use Phil\ActivitypubBundle\Application\Inbox;
use Phil\ActivitypubBundle\Application\InboxOutcome;
use Phil\ActivitypubBundle\Application\InstancePolicy;
use Phil\ActivitypubBundle\Application\Outbox;
use Phil\ActivitypubBundle\Application\Signature\HttpSignatureVerifier;
use Phil\ActivitypubBundle\Domain\ActorType;
use Phil\ActivitypubBundle\Domain\Exception\InstanceRefused;
use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\Exception\SignatureRefused;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Follower;
use Phil\ActivitypubBundle\Domain\ValueObject\FollowRequest;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryDeliveryQueue;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryFollowerStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryFollowingStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryFollowRequestStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemorySeenSignatureStore;
use Phil\ActivitypubBundle\Tests\Fixtures\Actors;
use Phil\ActivitypubBundle\Tests\Fixtures\Dispatcher;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use Phil\ActivitypubBundle\Tests\Fixtures\Remotes;
use Phil\ActivitypubBundle\Tests\Fixtures\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Followers::class)]
#[CoversClass(HttpSignatureVerifier::class)]
#[CoversClass(Inbox::class)]
#[CoversClass(RemoteActorGone::class)]
#[CoversClass(ActivityReceived::class)]
final class InboxTest extends TestCase
{
    private const string CAROL = 'https://example.com/actors/carol';

    private const string DELETE = 'https://remote.example/deletes/1';

    private InMemoryFollowerStore $followers;

    private InMemoryDeliveryQueue $queue;

    private Dispatcher $dispatcher;

    private Remotes $remotes;

    protected function setUp(): void
    {
        $this->followers = new InMemoryFollowerStore();
        $this->queue = new InMemoryDeliveryQueue();
        $this->dispatcher = new Dispatcher();
        $this->remotes = new Remotes(Federation::remote());
    }

    public function testAFollowIsKeptAndAccepted(): void
    {
        $outcome = $this->inbox()->receive(Federation::signed($this->follow()));

        self::assertSame(InboxOutcome::Followed, $outcome);
        self::assertEquals([Follower::of(Federation::remote())], $this->followers->followersOf(Federation::local()->actor->id));
        self::assertCount(1, $this->queue->deliveries);
        self::assertStringContainsString('"type":"Accept"', $this->queue->deliveries[0]->body);
        self::assertSame([], $this->dispatcher->events);
    }

    public function testAFollowOfAnUnknownActorIsIgnored(): void
    {
        self::assertSame(InboxOutcome::Ignored, $this->inbox()->receive(Federation::signed($this->follow('https://example.com/actors/nobody'))));
        self::assertSame([], $this->queue->deliveries);
    }

    public function testAFollowOfWhatIsNotAnAddressIsIgnored(): void
    {
        self::assertSame(InboxOutcome::Ignored, $this->inbox()->receive(Federation::signed($this->follow('alice'))));
        self::assertSame(InboxOutcome::Ignored, $this->inbox()->receive(Federation::signed($this->follow(['type' => 'Person']))));
    }

    public function testAnUndoneFollowRemovesTheFollower(): void
    {
        $alice = Federation::local()->actor->id;
        $this->followers->add($alice, Follower::of(Federation::remote()));
        $this->followers->add($alice, Follower::of(Federation::remote('https://remote.example/users/carol')));

        $outcome = $this->inbox()->receive(Federation::signed($this->undo(['type' => 'Follow', 'object' => Federation::LOCAL])));

        self::assertSame(InboxOutcome::Unfollowed, $outcome);
        self::assertSame(['https://remote.example/users/carol'], array_map(static fn (Follower $follower): string => $follower->actor->value, $this->followers->followersOf($alice)));
    }

    public function testAnUndoneFollowOfNobodyIsIgnored(): void
    {
        self::assertSame(InboxOutcome::Ignored, $this->inbox()->receive(Federation::signed($this->undo(['type' => 'Follow', 'object' => 'https://example.com/actors/nobody']))));
        self::assertSame(InboxOutcome::Ignored, $this->inbox()->receive(Federation::signed($this->undo(['type' => 'Follow', 'object' => ['id' => Federation::LOCAL]]))));
    }

    public function testAnotherUndoIsHandedOn(): void
    {
        self::assertSame(InboxOutcome::Received, $this->inbox()->receive(Federation::signed($this->undo(['type' => 'Like', 'object' => Federation::LOCAL]))));
        self::assertSame(InboxOutcome::Received, $this->inbox()->receive(Federation::signed($this->undo('https://remote.example/follows/1'))));
    }

    public function testAnyOtherActivityIsHandedToTheListeners(): void
    {
        $alice = Federation::local();
        $body = json_encode(['id' => 'https://remote.example/notes/1/create', 'type' => 'Create', 'actor' => Federation::REMOTE, 'object' => ['type' => 'Note']], \JSON_THROW_ON_ERROR);

        self::assertSame(InboxOutcome::Received, $this->inbox()->receive(Federation::signed($body), $alice));

        self::assertCount(1, $this->dispatcher->events);
        $event = $this->dispatcher->events[0];
        self::assertInstanceOf(ActivityReceived::class, $event);
        self::assertSame('https://remote.example/notes/1/create', $event->activity->id->value);
        self::assertSame(Federation::REMOTE, $event->sender->id->value);
        self::assertSame($alice, $event->recipient);
    }

    public function testABlockedServerIsRefusedBeforeAnyRequest(): void
    {
        $this->expectException(InstanceRefused::class);

        try {
            $this->inbox(new InstancePolicy(['remote.example']))->receive(Federation::signed($this->follow()));
        } finally {
            self::assertSame([], $this->remotes->fetched);
        }
    }

    public function testAMalformedBodyIsRefused(): void
    {
        $this->expectException(InvalidDocument::class);

        $this->inbox()->receive(Federation::signed('{"type":"Follow"}'));
    }

    public function testTheSignerMustBeTheActor(): void
    {
        $carol = 'https://remote.example/users/carol';
        $this->remotes = new Remotes(Federation::remote(), Federation::remote($carol));

        $this->expectException(SignatureRefused::class);
        $this->expectExceptionMessageIsOrContains('the signer is not the actor of the activity');

        try {
            $this->inbox()->receive(Federation::signed($this->follow(), signer: $carol));
        } finally {
            self::assertSame([], $this->followers->followersOf(Federation::local()->actor->id));
        }
    }

    public function testAnUnsignedActivityIsRefused(): void
    {
        $this->expectException(SignatureRefused::class);

        $signed = Federation::signed($this->follow());
        $this->inbox()->receive(new InboundRequest('POST', $signed->target, array_diff_key($signed->headers, ['signature' => true]), $signed->body));
    }

    public function testADepartureForgetsTheActor(): void
    {
        $site = new Site();
        $site->followedBy(Federation::REMOTE, 'https://remote.example/users/dan');
        $site->follows->follow(Site::actor(), Federation::remote());
        $site->stores->requests->hold(Address::of(self::CAROL), new FollowRequest(Address::of(self::DELETE), Follower::of(Federation::remote()), Federation::at()));

        self::assertSame(InboxOutcome::Received, $site->inbox(new Remotes(Federation::remote()))->receive(Federation::signed($this->delete(Federation::REMOTE))));
        self::assertSame(1, $site->stores->followers->countOf(Address::of(Federation::LOCAL)));
        self::assertSame([], $site->follows->of(Site::actor()));
        self::assertSame([], $site->stores->requests->pending(Address::of(self::CAROL), 10));
        self::assertCount(2, $site->dispatcher->events);
        self::assertEquals(new RemoteActorGone(Address::of(Federation::REMOTE)), $site->dispatcher->events[0]);
        self::assertInstanceOf(ActivityReceived::class, $site->dispatcher->events[1]);
    }

    /**
     * @return iterable<string, array{Remotes}>
     */
    public static function departures(): iterable
    {
        yield 'signed' => [new Remotes(Federation::remote())];
        yield 'on the word of its server' => [new Remotes()->answering(410)];
    }

    #[DataProvider('departures')]
    public function testADepartureHoldsBackTheTextsAGroupStillRelays(Remotes $remotes): void
    {
        $site = new Site();
        $site->followedBy('https://other.example/users/dan');
        new GroupRelay($site->outbox, $site->texts)->announce(Site::actor(ActorType::Group), Activity::fromArray([
            'id' => 'https://remote.example/a/1',
            'type' => 'Create',
            'actor' => Federation::REMOTE,
            'object' => ['id' => 'https://remote.example/notes/1', 'type' => 'Note', 'content' => 'Text'],
            'to' => [Activity::PUBLIC, Federation::LOCAL],
        ]));
        $waiting = $site->queue->deliveries[0];
        self::assertSame($waiting, $site->texts->refresh($waiting));

        $site->inbox($remotes)->receive(Federation::signed($this->delete(Federation::REMOTE)));

        self::assertNull($site->texts->refresh($waiting));
    }

    public function testAnInboxBuiltWithoutTheTextsForgetsTheActorToo(): void
    {
        $this->followers->add(Address::of(Federation::LOCAL), Follower::of(Federation::remote()));

        $this->inbox()->receive(Federation::signed($this->delete(Federation::REMOTE)));

        self::assertSame(0, $this->followers->countOf(Address::of(Federation::LOCAL)));
        self::assertEquals(new RemoteActorGone(Address::of(Federation::REMOTE)), $this->dispatcher->events[0]);
    }

    public function testTheDeletionOfAnotherActorForgetsNobody(): void
    {
        $site = new Site();
        $site->followedBy(Federation::REMOTE, 'https://remote.example/users/dan');
        $site->inbox(new Remotes(Federation::remote()))->receive(Federation::signed($this->delete('https://remote.example/users/dan')));

        self::assertSame(2, $site->stores->followers->countOf(Address::of(Federation::LOCAL)));
        self::assertCount(1, $site->dispatcher->events);
    }

    /**
     * @return iterable<string, array{?int, string, bool}>
     */
    public static function goneServers(): iterable
    {
        yield 'gone' => [410, Federation::REMOTE, true];
        yield 'not found' => [404, Federation::REMOTE, false];
        yield 'silent' => [null, Federation::REMOTE, false];
        yield 'gone, for the word of another' => [410, 'https://remote.example/users/dan', false];
    }

    #[DataProvider('goneServers')]
    public function testAnErasedActorIsForgottenOnTheWordOfItsServer(?int $status, string $object, bool $forgotten): void
    {
        $site = new Site();
        $site->followedBy(Federation::REMOTE);

        $inbox = $site->inbox(new Remotes()->answering($status));

        if (!$forgotten) {
            $this->expectException(SignatureRefused::class);
        }

        self::assertSame(InboxOutcome::Received, $inbox->receive(Federation::signed($this->delete($object))));
        self::assertSame(0, $site->stores->followers->countOf(Address::of(Federation::LOCAL)));
        self::assertEquals([new RemoteActorGone(Address::of(Federation::REMOTE))], $site->dispatcher->events);
    }

    public function testTheErasedOwnerOfAKeyDoesNotSpeakForAnother(): void
    {
        $site = new Site();
        $remotes = new Remotes(Federation::remote())->answering(410);

        $this->expectException(SignatureRefused::class);

        $site->inbox($remotes)->receive(Federation::signed($this->delete(Federation::REMOTE), signer: 'https://remote.example/users/gone'));
    }

    public function testAnActorStillThereWithAFalseSignatureIsNotForgotten(): void
    {
        $this->expectException(SignatureRefused::class);

        new Site()->inbox(new Remotes(Federation::remote()))->receive(Federation::signed($this->delete(Federation::REMOTE), override: ['Date' => 'x']));
    }

    public function testAnActorWhoseDocumentNoLongerReadsIsNotForgotten(): void
    {
        $remotes = self::createStub(RemoteActors::class);
        $remotes->method('fetch')->willThrowException(InvalidDocument::notJson());

        $this->expectException(SignatureRefused::class);

        new Site()->inbox($remotes)->receive(Federation::signed($this->delete(Federation::REMOTE)));
    }

    public function testAnotherActivityOfAnErasedActorIsRefused(): void
    {
        $this->expectException(SignatureRefused::class);

        new Site()->inbox(new Remotes()->answering(410))->receive(Federation::signed($this->follow()));
    }

    public function testTheKeyOfAnotherServerIsNotEvenRead(): void
    {
        $remotes = new Remotes(Federation::remote('https://other.example/users/eve'));

        try {
            new Site()->inbox($remotes)->receive(Federation::signed($this->follow(), signer: 'https://other.example/users/eve'));
            self::fail('A key of another server was accepted.');
        } catch (SignatureRefused $signatureRefused) {
            self::assertStringContainsString('the key is not of the server of the actor', $signatureRefused->getMessage());
        }

        self::assertSame([], $remotes->fetched);
    }

    public function testTheAnswerToAFollowIsKept(): void
    {
        $site = new Site();
        $follow = $site->follows->follow(Site::actor(), Federation::remote())->follow->value;
        $inbox = $site->inbox(new Remotes(Federation::remote()));
        $answer = static fn (string $type): string => json_encode(['id' => 'https://remote.example/answers/'.$type, 'type' => $type, 'actor' => Federation::REMOTE, 'object' => $follow], \JSON_THROW_ON_ERROR);

        $inbox->receive(Federation::signed($answer('Accept')));
        self::assertTrue($site->follows->of(Site::actor())[0]->accepted);

        $inbox->receive(Federation::signed($answer('Reject')));
        self::assertSame([], $site->follows->of(Site::actor()));
        self::assertCount(2, $site->dispatcher->events);
    }

    /**
     * An activity relayed inside an announce was signed by the relay, not by its author.
     */
    public function testAnActivityInsideAnAnnounceIsNotTakenAsItsAuthors(): void
    {
        $site = new Site();
        $site->followedBy('https://other.example/users/eve');

        $body = json_encode([
            'id' => 'https://remote.example/announces/1',
            'type' => 'Announce',
            'actor' => Federation::REMOTE,
            'object' => ['id' => 'https://other.example/delete/1', 'type' => 'Delete', 'actor' => 'https://other.example/users/eve', 'object' => 'https://other.example/users/eve'],
        ], \JSON_THROW_ON_ERROR);
        $site->inbox(new Remotes(Federation::remote()))->receive(Federation::signed($body));

        self::assertSame(1, $site->stores->followers->countOf(Address::of(Federation::LOCAL)));
        self::assertCount(1, $site->dispatcher->events);
        self::assertInstanceOf(ActivityReceived::class, $site->dispatcher->events[0]);
        self::assertSame(Federation::REMOTE, $site->dispatcher->events[0]->sender->id->value);
    }

    private function delete(string $object): string
    {
        return json_encode(['id' => self::DELETE, 'type' => 'Delete', 'actor' => Federation::REMOTE, 'object' => $object], \JSON_THROW_ON_ERROR);
    }

    /**
     * @param string|array<string, mixed> $object
     */
    private function follow(string|array $object = Federation::LOCAL): string
    {
        return json_encode(['id' => 'https://remote.example/follows/1', 'type' => 'Follow', 'actor' => Federation::REMOTE, 'object' => $object], \JSON_THROW_ON_ERROR);
    }

    /**
     * @param string|array<string, mixed> $object
     */
    private function undo(string|array $object): string
    {
        return json_encode(['id' => 'https://remote.example/undo/1', 'type' => 'Undo', 'actor' => Federation::REMOTE, 'object' => $object], \JSON_THROW_ON_ERROR);
    }

    private function inbox(InstancePolicy $policy = new InstancePolicy()): Inbox
    {
        $outbox = new Outbox($this->followers, $this->queue);

        return new Inbox(
            new HttpSignatureVerifier($this->remotes, new InMemorySeenSignatureStore(), new MockClock(Federation::at())),
            $policy,
            new Actors(Federation::local()),
            new Followers($this->followers, new InMemoryFollowRequestStore(), $outbox, $this->dispatcher, new MockClock(Federation::at())),
            new Follows(new InMemoryFollowingStore(), $outbox),
            $this->dispatcher,
        );
    }
}
