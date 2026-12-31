<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Application;

use Phil\ActivitypubBundle\Application\Departure;
use Phil\ActivitypubBundle\Application\Event\FollowRequested;
use Phil\ActivitypubBundle\Application\Followers;
use Phil\ActivitypubBundle\Application\Follows;
use Phil\ActivitypubBundle\Application\InboxOutcome;
use Phil\ActivitypubBundle\Application\Outbox;
use Phil\ActivitypubBundle\Domain\ActivityType;
use Phil\ActivitypubBundle\Domain\NoteType;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\ActorKey;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Follower;
use Phil\ActivitypubBundle\Domain\ValueObject\Following;
use Phil\ActivitypubBundle\Domain\ValueObject\FollowRequest;
use Phil\ActivitypubBundle\Domain\ValueObject\Note;
use Phil\ActivitypubBundle\Domain\ValueObject\PublishedObject;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use Phil\ActivitypubBundle\Tests\Fixtures\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Outbox::class)]
#[CoversClass(Departure::class)]
#[CoversClass(FollowRequest::class)]
#[CoversClass(FollowRequested::class)]
#[CoversClass(Followers::class)]
#[CoversClass(Following::class)]
#[CoversClass(Follows::class)]
final class FollowingTest extends TestCase
{
    private const string FOLLOW = 'https://remote.example/follows/1';

    private const string SPAM = 'https://spam.example/users/x';

    private Site $site;

    protected function setUp(): void
    {
        $this->site = new Site();
    }

    public function testAFollowWaitsForAnActorThatApprovesByHand(): void
    {
        $alice = Site::actor(approves: true);

        self::assertSame(InboxOutcome::Held, $this->site->followers->receive($alice, $this->followOf(), Federation::remote()));
        self::assertFalse($this->site->stores->followers->has($alice->actor->id, Address::of(Federation::REMOTE)));
        self::assertSame([], $this->site->queue->deliveries);

        $pending = $this->site->followers->pending($alice);
        self::assertCount(1, $pending);
        self::assertSame(self::FOLLOW, $pending[0]->follow->value);
        self::assertEquals(Federation::at(), $pending[0]->askedAt);
        self::assertEquals([new FollowRequested($alice, $pending[0])], $this->site->dispatcher->events);

        $this->site->followers->receive($alice, $this->followOf(), Federation::remote());
        self::assertCount(1, $this->site->followers->pending($alice));
    }

    public function testAFollowerAcceptedAlreadyIsAnsweredAtOnce(): void
    {
        $alice = Site::actor(approves: true);
        $this->site->followedBy(Federation::REMOTE);

        self::assertSame(InboxOutcome::Followed, $this->site->followers->receive($alice, $this->followOf(), Federation::remote()));
        self::assertSame('Accept', $this->site->lastActivity()['type'] ?? null);
        self::assertSame([], $this->site->dispatcher->events);
    }

    public function testAnActorThatNoLongerApprovesByHandForgetsTheOldRequest(): void
    {
        $this->site->followers->receive(Site::actor(approves: true), $this->followOf(), Federation::remote());
        $this->site->followers->receive(Site::actor(), $this->followOf(), Federation::remote());

        self::assertSame([], $this->site->followers->pending(Site::actor()));
        self::assertSame(1, $this->site->stores->followers->countOf(Address::of(Federation::LOCAL)));
    }

    public function testARequestIsAccepted(): void
    {
        $alice = Site::actor(approves: true);
        $bob = Address::of(Federation::REMOTE);
        $this->site->followers->receive($alice, $this->followOf(), Federation::remote());

        self::assertTrue($this->site->followers->accept($alice, $bob));
        self::assertTrue($this->site->stores->followers->has($alice->actor->id, $bob));
        self::assertSame([], $this->site->followers->pending($alice));
        self::assertSame([['https://remote.example/users/bob/inbox', [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => Federation::LOCAL.'#accepts/'.hash('sha256', self::FOLLOW),
            'type' => 'Accept',
            'actor' => Federation::LOCAL,
            'object' => [
                '@context' => 'https://www.w3.org/ns/activitystreams',
                'id' => self::FOLLOW,
                'type' => 'Follow',
                'actor' => Federation::REMOTE,
                'object' => Federation::LOCAL,
            ],
            'to' => [Federation::REMOTE],
        ]]], $this->site->sent());
        self::assertFalse($this->site->followers->accept($alice, $bob));
        self::assertFalse($this->site->followers->reject($alice, $bob));
        self::assertCount(1, $this->site->queue->deliveries);
    }

    public function testBothWaysToAcceptGiveTheSameIdentifier(): void
    {
        $this->site->outbox->accept(Site::actor(), $this->followOf(), Federation::remote());

        self::assertSame(Federation::LOCAL.'#accepts/'.hash('sha256', self::FOLLOW), $this->site->lastActivity()['id'] ?? null);
    }

    public function testARequestIsRejected(): void
    {
        $alice = Site::actor(approves: true);
        $bob = Address::of(Federation::REMOTE);
        $this->site->followers->receive($alice, $this->followOf(), Federation::remote());

        self::assertTrue($this->site->followers->reject($alice, $bob));
        self::assertFalse($this->site->stores->followers->has($alice->actor->id, $bob));
        self::assertSame([], $this->site->followers->pending($alice));
        self::assertSame('Reject', $this->site->lastActivity()['type'] ?? null);
        self::assertSame(Federation::LOCAL.'#rejects/'.hash('sha256', self::FOLLOW), $this->site->lastActivity()['id'] ?? null);
    }

    public function testARequestTakenBackNoLongerWaits(): void
    {
        $alice = Site::actor(approves: true);
        $this->site->followers->receive($alice, $this->followOf(), Federation::remote());
        $this->site->followers->leave($alice, Address::of(Federation::REMOTE));

        self::assertSame([], $this->site->followers->pending($alice));
    }

    public function testAFollowerThatLeavesIsRemoved(): void
    {
        $this->site->followedBy(Federation::REMOTE);
        $this->site->followers->leave(Site::actor(), Address::of(Federation::REMOTE));

        self::assertSame(0, $this->site->stores->followers->countOf(Address::of(Federation::LOCAL)));
    }

    public function testTheRequestsAreReadWithinBounds(): void
    {
        $alice = Site::actor(approves: true);

        for ($i = 0; $i < 1002; ++$i) {
            $id = Address::of('https://remote.example/users/'.$i);
            $this->site->stores->requests->hold($alice->actor->id, new FollowRequest($id, new Follower($id, $id), Federation::at()));
        }

        self::assertCount(100, $this->site->followers->pending($alice));
        self::assertCount(1000, $this->site->followers->pending($alice, 1001));
        self::assertCount(1, $this->site->followers->pending($alice, 0));
    }

    public function testAnActorIsFollowed(): void
    {
        $alice = Site::actor();
        $following = $this->site->follows->follow($alice, Federation::remote());

        self::assertFalse($following->accepted);
        self::assertMatchesRegularExpression('~^'.preg_quote(Federation::LOCAL, '~').'#follows/[0-9a-f]{32}$~', $following->follow->value);
        self::assertSame([$following], $this->site->follows->of($alice));
        self::assertSame([['https://remote.example/users/bob/inbox', [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $following->follow->value,
            'type' => 'Follow',
            'actor' => Federation::LOCAL,
            'object' => Federation::REMOTE,
            'to' => [Federation::REMOTE],
        ]]], $this->site->sent());
    }

    public function testAFollowAskedAgainKeepsItsAddressUntilItIsAccepted(): void
    {
        $alice = Site::actor();
        $first = $this->site->follows->follow($alice, Federation::remote());

        self::assertSame($first->follow->value, $this->site->follows->follow($alice, Federation::remote())->follow->value);
        self::assertCount(2, $this->site->queue->deliveries);

        $this->site->follows->answered($this->answer(ActivityType::Accept, $first->follow->value), Federation::remote());

        self::assertTrue($this->site->follows->follow($alice, Federation::remote())->accepted);
        self::assertCount(2, $this->site->queue->deliveries);
    }

    public function testTheAnswerMayHoldTheFollowWhole(): void
    {
        $alice = Site::actor();
        $follow = $this->site->follows->follow($alice, Federation::remote())->follow->value;
        $this->site->follows->answered($this->answer(ActivityType::Accept, ['id' => $follow, 'type' => 'Follow']), Federation::remote());

        self::assertTrue($this->site->follows->of($alice)[0]->accepted);
    }

    public function testARefusedFollowIsForgotten(): void
    {
        $alice = Site::actor();
        $follow = $this->site->follows->follow($alice, Federation::remote())->follow->value;
        $this->site->follows->answered($this->answer(ActivityType::Reject, $follow), Federation::remote());

        self::assertSame([], $this->site->follows->of($alice));
    }

    public function testAnAnswerThatIsNotTheirsIsIgnored(): void
    {
        $alice = Site::actor();
        $follow = $this->site->follows->follow($alice, Federation::remote())->follow->value;
        $eve = Federation::remote('https://remote.example/users/eve');
        $this->site->follows->answered($this->answer(ActivityType::Accept, $follow), $eve);
        $this->site->follows->answered($this->answer(ActivityType::Reject, $follow), $eve);
        $this->site->follows->answered($this->answer(ActivityType::Accept, 'https://remote.example/unknown'), Federation::remote());
        $this->site->follows->answered($this->answer(ActivityType::Accept, 'not an address'), Federation::remote());
        $this->site->follows->answered($this->answer(ActivityType::Accept, ['type' => 'Follow']), Federation::remote());

        self::assertCount(1, $this->site->follows->of($alice));
        self::assertFalse($this->site->follows->of($alice)[0]->accepted);
    }

    public function testAFollowIsUndone(): void
    {
        $alice = Site::actor();
        $bob = Address::of(Federation::REMOTE);
        $follow = $this->site->follows->follow($alice, Federation::remote())->follow->value;

        self::assertTrue($this->site->follows->unfollow($alice, $bob));
        self::assertSame([], $this->site->follows->of($alice));
        $undo = $this->site->lastActivity();
        self::assertSame([$follow.'/undo', 'Undo', [Federation::REMOTE]], [$undo['id'] ?? null, $undo['type'] ?? null, $undo['to'] ?? null]);
        self::assertIsArray($undo['object'] ?? null);
        self::assertSame([$follow, 'Follow'], [$undo['object']['id'] ?? null, $undo['object']['type'] ?? null]);
        self::assertSame('https://remote.example/users/bob/inbox', $this->site->inboxes()[1]);
        self::assertFalse($this->site->follows->unfollow($alice, $bob));
    }

    public function testADepartureReachesTheFollowersAndTheActorsFollowed(): void
    {
        $alice = Site::actor();
        $this->site->followedBy(Federation::REMOTE, 'https://remote.example/users/dan');
        $this->site->stores->following->save($this->following('https://other.example/users/eve'));
        $this->site->stores->following->save($this->following('https://third.example/users/eve'));
        $this->site->stores->following->save($this->following(self::SPAM));

        self::assertSame(3, $this->site->departure->announce($alice));
        self::assertSame(['https://remote.example/inbox', 'https://other.example/users/eve/inbox', 'https://third.example/users/eve/inbox'], $this->site->inboxes());
        self::assertSame([
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => Federation::LOCAL.'#delete',
            'type' => 'Delete',
            'actor' => Federation::LOCAL,
            'object' => Federation::LOCAL,
            'to' => [Activity::PUBLIC],
        ], $this->site->lastActivity());
    }

    public function testADepartureKeepsTheTextsThatWaitFromLeavingAndLeavesItself(): void
    {
        $alice = Site::actor();
        $this->site->followedBy(Federation::REMOTE);
        $this->site->publisher->create($alice, new Note($this->site->publisher->address($alice, '1'), $alice->actor->id, NoteType::Note, 'Text', Federation::at()));
        $this->site->departure->announce($alice);
        [$text, $departure] = $this->site->queue->deliveries;

        self::assertNull($this->site->texts->refresh($text));
        self::assertSame($departure, $this->site->texts->refresh($departure));

        $this->site->departure->erase($alice->actor->id);

        self::assertNull($this->site->stores->objects->find($alice->actor->id));
        self::assertNull($this->site->texts->refresh($text));
    }

    public function testADepartureBuiltWithoutTheTextsIsAnnounced(): void
    {
        $stores = $this->site->stores;
        $alice = Site::actor();

        self::assertSame(0, new Departure($stores->followers, $stores->requests, $stores->following, $stores->objects, $stores->keys, $this->site->outbox)->announce($alice));
    }

    public function testAnErasureLeavesNothingOfTheActor(): void
    {
        $stores = $this->site->stores;
        $alice = Address::of(Federation::LOCAL);
        $carol = Address::of('https://example.com/actors/carol');

        foreach ([$alice, $carol] as $actor) {
            $stores->followers->add($actor, Follower::of(Federation::remote()));
            $stores->requests->hold($actor, new FollowRequest(Address::of(self::FOLLOW), Follower::of(Federation::remote()), Federation::at()));
            $stores->following->save($this->following(Federation::REMOTE, $actor));
            $stores->objects->save(new PublishedObject(Address::of($actor->value.'/objects/1'), $actor, [], true, Federation::at()));
            $stores->keys->add(new ActorKey($actor, 1, 'public', 'private'));
        }

        $this->site->departure->erase($alice);

        $left = static fn (Address $actor): array => [
            $stores->followers->countOf($actor),
            \count($stores->requests->pending($actor, 10)),
            \count($stores->following->followedBy($actor)),
            $stores->objects->countOf($actor),
            $stores->keys->current($actor) instanceof ActorKey ? 1 : 0,
        ];
        self::assertSame([0, 0, 0, 0, 0], $left($alice));
        self::assertSame([1, 1, 1, 1, 1], $left($carol));
    }

    private function following(string $remote, ?Address $local = null): Following
    {
        $local ??= Address::of(Federation::LOCAL);

        return new Following(Address::of($local->value.'#follows/'.hash('sha256', $remote)), $local, Address::of($remote), Address::of($remote.'/inbox'));
    }

    private function followOf(): Activity
    {
        return Activity::of(Address::of(self::FOLLOW), ActivityType::Follow, Address::of(Federation::REMOTE), Federation::LOCAL);
    }

    /**
     * @param string|array<string, string> $object
     */
    private function answer(ActivityType $type, string|array $object): Activity
    {
        return Activity::of(Address::of('https://remote.example/answers/1'), $type, Address::of(Federation::REMOTE), $object);
    }
}
