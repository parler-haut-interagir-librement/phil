<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Application;

use InvalidArgumentException;
use Phil\ActivitypubBundle\Application\GroupRelay;
use Phil\ActivitypubBundle\Application\Outbox;
use Phil\ActivitypubBundle\Application\Votes;
use Phil\ActivitypubBundle\Domain\ActivityType;
use Phil\ActivitypubBundle\Domain\ActorType;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use Phil\ActivitypubBundle\Tests\Fixtures\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Outbox::class)]
#[CoversClass(Activity::class)]
#[CoversClass(GroupRelay::class)]
#[CoversClass(Votes::class)]
final class GroupsAndVotesTest extends TestCase
{
    private const string NOTE = 'https://remote.example/notes/1';

    private const string ACTIVITY = 'https://remote.example/a/1';

    private Site $site;

    protected function setUp(): void
    {
        $this->site = new Site();
        $this->site->followedBy(Federation::REMOTE);
    }

    public function testAGroupAnnouncesATextTwice(): void
    {
        $document = [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => self::ACTIVITY,
            'type' => 'Create',
            'actor' => Federation::REMOTE,
            'object' => ['id' => self::NOTE, 'type' => 'Page'],
            'to' => [Activity::PUBLIC, Federation::LOCAL],
            'extra' => 'kept',
        ];

        self::assertSame(2, new GroupRelay($this->site->outbox)->announce(Site::actor(ActorType::Group), Activity::fromArray($document)));

        unset($document['@context']);
        $announce = static fn (string $of, mixed $object): array => [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => Federation::LOCAL.'#announces/'.hash('sha256', $of),
            'type' => 'Announce',
            'actor' => Federation::LOCAL,
            'object' => $object,
            'to' => [Activity::PUBLIC],
            'cc' => [Federation::LOCAL.'/followers'],
        ];
        self::assertSame([
            ['https://remote.example/inbox', $announce(self::ACTIVITY, $document)],
            ['https://remote.example/inbox', $announce(self::NOTE, self::NOTE)],
        ], $this->site->sent());
    }

    public function testATextOfTheSiteIsAnnouncedToo(): void
    {
        $activity = Activity::of(Address::of(self::ACTIVITY), ActivityType::Like, Address::of(Federation::REMOTE), self::NOTE, [Federation::LOCAL]);

        self::assertSame(1, new GroupRelay($this->site->outbox)->announce(Site::actor(ActorType::Group), $activity));
        self::assertSame(['id' => self::ACTIVITY, 'type' => 'Like', 'actor' => Federation::REMOTE, 'object' => self::NOTE, 'to' => [Federation::LOCAL]], $this->site->lastActivity()['object'] ?? null);
    }

    public function testACreationWithoutAddressIsAnnouncedOnce(): void
    {
        $activity = Activity::fromArray(['id' => self::ACTIVITY, 'type' => 'Create', 'actor' => Federation::REMOTE, 'object' => ['type' => 'Note'], 'to' => [Activity::PUBLIC], 'cc' => Federation::LOCAL]);

        self::assertSame(1, new GroupRelay($this->site->outbox)->announce(Site::actor(ActorType::Group), $activity));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool, ActorType}>
     */
    public static function announced(): iterable
    {
        $group = ActorType::Group;

        yield 'addressed by to' => [['to' => [Federation::LOCAL, Activity::PUBLIC]], true, $group];
        yield 'addressed by the audience in text' => [['to' => 'as:Public', 'audience' => Federation::LOCAL], true, $group];
        yield 'addressed by the audience in a list' => [['cc' => 'Public', 'audience' => [Federation::LOCAL]], true, $group];
        yield 'addressed by the object' => [['to' => Activity::PUBLIC, 'object' => ['type' => 'Note', 'to' => Federation::LOCAL]], true, $group];
        yield 'addressed by the copy of the object' => [['to' => Activity::PUBLIC, 'object' => ['type' => 'Note', 'cc' => [Federation::LOCAL]]], true, $group];
        yield 'addressed by the audience of the object' => [['to' => Activity::PUBLIC, 'object' => ['type' => 'Note', 'audience' => Federation::LOCAL]], true, $group];
        yield 'not addressed' => [['to' => Activity::PUBLIC], false, $group];
        yield 'a text not public' => [['to' => Federation::LOCAL], false, $group];
        yield 'a change not public' => [['type' => 'Update', 'to' => Federation::LOCAL], false, $group];
        yield 'a like not public' => [['type' => 'Like', 'to' => Federation::LOCAL], true, $group];
        yield 'a dislike' => [['type' => 'Dislike', 'to' => Federation::LOCAL], true, $group];
        yield 'a deletion' => [['type' => 'Delete', 'to' => Federation::LOCAL], true, $group];
        yield 'an undoing' => [['type' => 'Undo', 'to' => Federation::LOCAL], true, $group];
        yield 'another announce' => [['type' => 'Announce', 'to' => [Federation::LOCAL, Activity::PUBLIC]], false, $group];
        yield 'an actor that is no group' => [['to' => [Federation::LOCAL, Activity::PUBLIC]], false, ActorType::Person];
    }

    /**
     * @param array<string, mixed> $activity
     */
    #[DataProvider('announced')]
    public function testWhatAGroupAnnounces(array $activity, bool $announced, ActorType $type): void
    {
        $group = Site::actor($type);
        $read = Activity::fromArray(['id' => self::ACTIVITY, 'type' => 'Create', 'actor' => Federation::REMOTE, 'object' => self::NOTE, ...$activity]);
        $relay = new GroupRelay($this->site->outbox);

        self::assertSame($announced, $relay->canAnnounce($group, $read));

        if (!$announced) {
            $this->expectExceptionObject(new InvalidArgumentException('The group "'.Federation::LOCAL.'" cannot announce "'.self::ACTIVITY.'": it is not written to it, or not to announce.'));
            $relay->announce($group, $read);
        }
    }

    public function testAVoteStaysOnTheSiteByDefault(): void
    {
        $votes = new Votes($this->site->outbox);

        self::assertFalse($votes->like(Site::actor(), Address::of(self::NOTE), Federation::remote()));
        self::assertFalse($votes->dislike(Site::actor(), Address::of(self::NOTE), Federation::remote()));
        self::assertSame([], $this->site->queue->deliveries);
    }

    public function testAVoteIsSentAndTakenBack(): void
    {
        $votes = new Votes($this->site->outbox, true);
        $note = Address::of(self::NOTE);
        $vote = static fn (string $type): array => [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => Federation::LOCAL.'#'.strtolower($type).'s/'.hash('sha256', self::NOTE),
            'type' => $type,
            'actor' => Federation::LOCAL,
            'object' => self::NOTE,
            'to' => [Federation::REMOTE],
        ];

        self::assertTrue($votes->like(Site::actor(), $note, Federation::remote()));
        self::assertTrue($votes->dislike(Site::actor(), $note, Federation::remote()));
        self::assertSame([['https://remote.example/users/bob/inbox', $vote('Like')], ['https://remote.example/users/bob/inbox', $vote('Dislike')]], $this->site->sent());

        // Taken back even after the site stopped sending votes.
        new Votes($this->site->outbox)->undo(Site::actor(), ActivityType::Dislike, $note, Federation::remote());
        $undo = $this->site->lastActivity();
        self::assertMatchesRegularExpression('~^'.preg_quote($vote('Dislike')['id'], '~').'/undo-[0-9a-f]{16}$~', \is_string($undo['id'] ?? null) ? $undo['id'] : '');
        self::assertSame(['Undo', $vote('Dislike'), [Federation::REMOTE]], [$undo['type'] ?? null, $undo['object'] ?? null, $undo['to'] ?? null]);
        new Votes($this->site->outbox)->undo(Site::actor(), ActivityType::Like, $note, Federation::remote());
        self::assertSame($vote('Like'), $this->site->lastActivity()['object'] ?? null);
    }

    public function testOnlyAVoteIsTakenBack(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('"Follow" is not a vote.'));

        new Votes($this->site->outbox)->undo(Site::actor(), ActivityType::Follow, Address::of(self::NOTE), Federation::remote());
    }
}
