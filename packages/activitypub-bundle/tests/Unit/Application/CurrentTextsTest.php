<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Application;

use Phil\ActivitypubBundle\Application\Delivery\CurrentTexts;
use Phil\ActivitypubBundle\Application\Delivery\Delivery;
use Phil\ActivitypubBundle\Application\GroupRelay;
use Phil\ActivitypubBundle\Domain\ActivityType;
use Phil\ActivitypubBundle\Domain\ActorType;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\PublishedObject;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryObjectStore;
use Phil\ActivitypubBundle\Tests\Fixtures\Actors;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use Phil\ActivitypubBundle\Tests\Fixtures\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(CurrentTexts::class)]
#[CoversClass(GroupRelay::class)]
final class CurrentTextsTest extends TestCase
{
    private const string OURS = Federation::LOCAL.'/objects/1';

    private const string GROUP = 'https://example.com/actors/club';

    private const string THEIRS = 'https://remote.example/notes/1';

    private InMemoryObjectStore $objects;

    private CurrentTexts $texts;

    protected function setUp(): void
    {
        $this->objects = new InMemoryObjectStore();
        $this->texts = new CurrentTexts($this->objects, new MockClock(Federation::at()));
    }

    public function testATextUnchangedLeavesTheDeliveryAsItIs(): void
    {
        $this->objects->save($this->ours('Before'));
        $delivery = $this->delivery($this->activity('Create', $this->ours('Before')->document));

        self::assertSame($delivery, $this->texts->refresh($delivery));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function carriers(): iterable
    {
        yield 'its creation' => ['Create'];
        yield 'an earlier correction' => ['Update'];
    }

    #[DataProvider('carriers')]
    public function testACorrectedTextLeavesAsItIsNow(string $type): void
    {
        $this->objects->save($this->ours('Après / after'));
        $sent = $this->activity($type, $this->ours('Before')->document);
        $delivery = $this->delivery($sent);

        self::assertEquals(
            new Delivery($delivery->inbox, $delivery->actor, $this->json(array_replace($sent, ['object' => $this->ours('Après / after')->document])), $delivery->servers),
            $this->texts->refresh($delivery),
        );
        self::assertSame(
            array_replace($this->announce($sent), ['object' => array_replace($sent, ['object' => $this->ours('Après / after')->document])]),
            json_decode($this->texts->refresh($this->delivery($this->announce($sent)))->body ?? '', true),
        );
    }

    #[DataProvider('carriers')]
    public function testADeletedTextIsNotSentWhateverCarriesIt(string $type): void
    {
        $this->objects->save($this->ours('Before')->delete(Federation::at()));
        $sent = $this->activity($type, $this->ours('Before')->document);

        self::assertNull($this->texts->refresh($this->delivery($sent)));
        self::assertNull($this->texts->refresh($this->delivery($this->announce($sent))));
        self::assertNull($this->texts->refresh($this->delivery($this->announce(self::OURS))));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function otherReaders(): iterable
    {
        yield 'in to' => [['to' => ['https://remote.example/users/dan']]];
        yield 'in cc' => [['cc' => []]];
    }

    /**
     * @param array<string, mixed> $readers
     */
    #[DataProvider('otherReaders')]
    public function testAReaderTheCorrectionLeavesOutDoesNotReceiveIt(array $readers): void
    {
        $before = $this->ours('Before')->document;
        $this->objects->save(new PublishedObject(Address::of(self::OURS), Address::of(Federation::LOCAL), [...$before, 'content' => 'After', ...$readers], false, Federation::at()));

        self::assertNull($this->texts->refresh($this->delivery($this->activity('Create', $before))));
    }

    public function testAnErasedTextOfTheSiteIsNotSent(): void
    {
        self::assertNull($this->texts->refresh($this->delivery($this->activity('Create', $this->ours('Before')->document))));
        self::assertNull($this->texts->refresh($this->delivery($this->announce($this->activity('Create', $this->ours('Before')->document)))));
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>|string, bool}>
     */
    public static function leftBehind(): iterable
    {
        $create = ['id' => 'https://example.com/a/1', 'type' => 'Create', 'actor' => Federation::LOCAL, 'object' => ['id' => self::OURS, 'to' => [Activity::PUBLIC], 'cc' => [Federation::LOCAL.'/followers']]];
        $page = array_replace($create, ['object' => ['id' => 'https://example.com/pages/1', 'content' => 'Text']]);

        yield 'its creation' => [$create, false];
        yield 'its correction' => [array_replace($create, ['type' => 'Update']), false];
        yield 'a text the application publishes itself' => [$page, false];
        yield 'its address, passed on by a group' => [self::OURS, true];
        yield 'its creation, relayed by a group' => [$create, true];
        yield 'a text the application publishes itself, relayed by a group' => [$page, true];
        yield 'what it passed on' => [['id' => 'https://example.com/a/2', 'type' => 'Announce', 'actor' => Federation::LOCAL, 'object' => ['id' => 'https://remote.example/a/1', 'type' => 'Like', 'actor' => Federation::REMOTE]], false];
    }

    /**
     * @param array<array-key, mixed>|string $sent
     */
    #[DataProvider('leftBehind')]
    public function testNoTextOfAnActorThatLeavesIsSentBeforeItsDataAreErased(array|string $sent, bool $relayed): void
    {
        $this->objects->save($this->ours('Text'));
        $delivery = $relayed ? $this->byTheGroup($sent) : $this->delivery((array) $sent);
        self::assertNotNull($this->texts->refresh($delivery));

        $this->texts->departed(Address::of(Federation::LOCAL));

        self::assertNull($this->texts->refresh($delivery));
        self::assertFalse($this->objects->find(Address::of(Federation::LOCAL))?->public);
        self::assertEquals($this->ours('Text'), $this->objects->find(Address::of(self::OURS)));
    }

    public function testTheDepartureItselfAndTheTextsOfTheOthersStillLeave(): void
    {
        $this->texts->departed(Address::of(Federation::LOCAL));
        $delete = $this->delivery(['type' => 'Delete', 'actor' => Federation::LOCAL, 'object' => Federation::LOCAL]);
        $relayed = $this->byTheGroup(['type' => 'Delete', 'actor' => Federation::LOCAL, 'object' => Federation::LOCAL]);
        $other = $this->byTheGroup($this->theirs('Create', 'Text'));

        self::assertSame($delete, $this->texts->refresh($delete));
        self::assertSame($relayed, $this->texts->refresh($relayed));
        self::assertSame($other, $this->texts->refresh($other));
    }

    public function testAGroupSendsNoTextOfAnActorTheSiteNoLongerReturns(): void
    {
        $page = ['type' => 'Create', 'actor' => Federation::LOCAL, 'object' => ['id' => 'https://example.com/pages/1', 'content' => 'Text']];
        $relayed = $this->byTheGroup($page);
        $theirs = $this->byTheGroup($this->theirs('Create', 'Text'));
        $group = Site::actor(ActorType::Group, id: self::GROUP);
        $left = new CurrentTexts($this->objects, new MockClock(), new Actors($group));
        $there = new CurrentTexts($this->objects, new MockClock(), new Actors($group, Site::actor()));

        self::assertNull($left->refresh($relayed));
        self::assertSame($relayed, $there->refresh($relayed));
        self::assertSame($theirs, $left->refresh($theirs));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function unknown(): iterable
    {
        $create = ['id' => 'https://example.com/a/1', 'type' => 'Create', 'actor' => Federation::LOCAL];

        yield 'no object' => [$create];
        yield 'an object without address' => [['object' => ['type' => 'Note'], ...$create]];
        yield 'an address that is none' => [['object' => ['id' => 'nowhere'], ...$create]];
        yield 'an address alone' => [['object' => self::OURS, ...$create]];
        yield 'a text the application publishes itself' => [['object' => ['id' => 'https://example.com/pages/1'], ...$create]];
        yield 'a text the application publishes under the address of its author' => [['object' => ['id' => Federation::LOCAL.'/pages/1'], ...$create]];
        yield 'no actor' => [['object' => ['id' => self::OURS], 'type' => 'Create']];
        yield 'another server with the same addresses' => [['object' => ['id' => Federation::REMOTE.'/objects/1'], ...$create, 'actor' => Federation::REMOTE]];
        yield 'no type' => [['object' => ['id' => self::OURS], 'actor' => Federation::LOCAL]];
    }

    /**
     * @param array<string, mixed> $activity
     */
    #[DataProvider('unknown')]
    public function testWhatTheSiteDoesNotKnowLeavesAsItIs(array $activity): void
    {
        $delivery = $this->delivery($activity);
        self::assertSame($delivery, $this->texts->refresh($delivery));

        $announced = $this->delivery($this->announce($activity));
        self::assertSame($announced, $this->texts->refresh($announced));
    }

    public function testABodyThatIsNoDocumentLeavesAsItIs(): void
    {
        $delivery = new Delivery(Address::of('https://remote.example/inbox'), Address::of(Federation::LOCAL), 'null', ['remote.example']);

        self::assertSame($delivery, $this->texts->refresh($delivery));
    }

    #[DataProvider('carriers')]
    public function testADeletionAlwaysLeaves(string $type): void
    {
        $this->objects->save($this->ours('Before')->delete(Federation::at()));
        $delete = $this->delivery($this->activity('Delete', ['id' => self::OURS, 'type' => 'Tombstone']));
        $undo = $this->delivery($this->activity('Undo', $this->activity($type, $this->ours('Before')->document)));

        self::assertSame($delete, $this->texts->refresh($delete));
        self::assertSame($undo, $this->texts->refresh($undo));
    }

    public function testAGroupNoLongerSendsATextCorrectedOnAnotherServer(): void
    {
        $created = $this->delivery($this->announce($this->theirs('Create', 'Before')));
        $first = $this->delivery($this->announce($this->theirs('Update', 'First')));
        $second = $this->delivery($this->announce($this->theirs('Update', 'Second')));
        $byAddress = $this->delivery($this->announce(self::THEIRS));

        $this->relay($this->theirs('Create', 'Before'));
        self::assertSame($created, $this->texts->refresh($created));
        self::assertNull($this->objects->find(Address::of(self::THEIRS)));

        $this->relay($this->theirs('Update', 'First'));
        self::assertNull($this->texts->refresh($created));
        self::assertSame($first, $this->texts->refresh($first));

        $this->relay($this->theirs('Update', 'Second'));
        self::assertNull($this->texts->refresh($first));
        self::assertSame($second, $this->texts->refresh($second));
        self::assertSame($byAddress, $this->texts->refresh($byAddress));

        $mark = $this->objects->find(Address::of(self::THEIRS));
        self::assertInstanceOf(PublishedObject::class, $mark);
        self::assertFalse($mark->public);
        self::assertStringNotContainsString('Second', $this->json($mark->document));
    }

    public function testAGroupNoLongerSendsATextDeletedOnAnotherServer(): void
    {
        $this->relay($this->theirs('Update', 'First'));
        $this->relay(array_replace($this->theirs('Delete', ''), ['object' => self::THEIRS]));
        // An Update that arrives after the Delete does not bring the text back.
        $this->relay($this->theirs('Update', 'First'));

        self::assertNull($this->texts->refresh($this->delivery($this->announce($this->theirs('Update', 'First')))));
        self::assertNull($this->texts->refresh($this->delivery($this->announce(self::THEIRS))));
    }

    public function testAGroupNoLongerSendsTheTextsOfADeletedAccount(): void
    {
        $this->relay(array_replace($this->theirs('Delete', ''), ['object' => Federation::REMOTE]));

        self::assertNull($this->texts->refresh($this->delivery($this->announce($this->theirs('Create', 'Before')))));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function relayedTexts(): iterable
    {
        yield 'a creation' => ['Create'];
        yield 'a correction' => ['Update'];
    }

    #[DataProvider('relayedTexts')]
    public function testAGroupNoLongerSendsTheTextsOfAnAccountThatLeft(string $type): void
    {
        $waiting = $this->byTheGroup($this->theirs($type, 'Text'));
        $dan = 'https://remote.example/users/dan';
        $other = $this->byTheGroup(array_replace($this->theirs('Create', 'Other'), ['actor' => $dan, 'object' => ['id' => $dan.'/notes/1', 'content' => 'Other']]));
        $this->relay($this->theirs($type, 'Text'));
        self::assertSame($waiting, $this->texts->refresh($waiting));

        $this->texts->departedElsewhere(Address::of(Federation::REMOTE));

        self::assertNull($this->texts->refresh($waiting));
        self::assertSame($other, $this->texts->refresh($other));

        // What the group relays of it afterwards is held back too.
        $this->relay($this->theirs('Create', 'Late'));
        self::assertNull($this->texts->refresh($this->byTheGroup($this->theirs('Create', 'Late'))));
    }

    public function testTheMarkOfAnAuthorHoldsNoText(): void
    {
        $this->relay($this->theirs('Create', 'Text'));

        $mark = $this->objects->find(Address::of(Federation::REMOTE));
        self::assertInstanceOf(PublishedObject::class, $mark);
        self::assertSame([false, false], [$mark->public, $mark->isDeleted()]);
        self::assertStringNotContainsString('Text', $this->json($mark->document));

        $this->relay($this->theirs('Update', 'Text'));
        self::assertSame($mark, $this->objects->find(Address::of(Federation::REMOTE)));
    }

    public function testADepartureOfAnAccountNoGroupRelayedLeavesNoMark(): void
    {
        $this->relay(array_replace($this->theirs('Like', ''), ['object' => self::THEIRS]));
        $this->texts->departedElsewhere(Address::of(Federation::REMOTE));

        self::assertNull($this->objects->find(Address::of(Federation::REMOTE)));
    }

    public function testTheDeletionOfARelayedAccountGivenToTheGroupMarksIt(): void
    {
        $this->relay($this->theirs('Create', 'Text'));
        $this->relay(array_replace($this->theirs('Delete', ''), ['object' => Federation::REMOTE]));

        self::assertNull($this->texts->refresh($this->byTheGroup($this->theirs('Create', 'Text'))));
    }

    public function testAMemberOfTheSiteRelayedIsNotMarked(): void
    {
        $member = 'https://example.com/users/ana';
        $this->relay(array_replace($this->theirs('Create', 'Text'), ['id' => $member.'/a/1', 'actor' => $member]));

        self::assertNull($this->objects->find(Address::of($member)));
    }

    public function testATextOfTheSiteIsNotReplacedByAMark(): void
    {
        $this->objects->save($this->ours('Kept'));

        foreach ([ActivityType::Update, ActivityType::Delete] as $type) {
            $this->texts->relayed(Activity::of(Address::of('https://remote.example/a/1'), $type, Address::of(Federation::REMOTE), self::OURS));
        }

        self::assertEquals($this->ours('Kept'), $this->objects->find(Address::of(self::OURS)));
    }

    public function testAnObjectWithoutAddressIsNotMarked(): void
    {
        $this->texts->relayed(Activity::of(Address::of('https://remote.example/a/1'), ActivityType::Update, Address::of(Federation::REMOTE), ['type' => 'Note']));

        self::assertNull($this->texts->refresh($this->delivery($this->activity('Create', $this->ours('Before')->document))));
        self::assertSame(0, $this->objects->countOf(Address::of(Federation::REMOTE)));
    }

    private function ours(string $content): PublishedObject
    {
        return new PublishedObject(Address::of(self::OURS), Address::of(Federation::LOCAL), [
            'id' => self::OURS,
            'type' => 'Note',
            'content' => $content,
            'to' => [Activity::PUBLIC],
            'cc' => [Federation::LOCAL.'/followers'],
        ], true, Federation::at());
    }

    /**
     * @return array<string, mixed>
     */
    private function theirs(string $type, string $content): array
    {
        return [
            'id' => 'https://remote.example/a/'.hash('sha256', $type.$content),
            'type' => $type,
            'actor' => Federation::REMOTE,
            'object' => ['id' => self::THEIRS, 'type' => 'Note', 'content' => $content],
            'to' => [Activity::PUBLIC, Federation::LOCAL],
        ];
    }

    /**
     * @param array<string, mixed> $activity
     */
    private function relay(array $activity): void
    {
        $site = new Site();
        new GroupRelay($site->outbox, $this->texts)->announce(Site::actor(ActorType::Group), Activity::fromArray($activity));
    }

    /**
     * @param array<array-key, mixed> $object
     *
     * @return array<string, mixed>
     */
    private function activity(string $type, array $object): array
    {
        return ['id' => self::OURS.'#activity', 'type' => $type, 'actor' => Federation::LOCAL, 'object' => $object, 'to' => [Activity::PUBLIC]];
    }

    /**
     * @param string|array<string, mixed> $object
     *
     * @return array<string, mixed>
     */
    private function announce(string|array $object): array
    {
        return ['id' => Federation::LOCAL.'#announces/1', 'type' => 'Announce', 'actor' => Federation::LOCAL, 'object' => $object, 'to' => [Activity::PUBLIC]];
    }

    /**
     * @param array<array-key, mixed>|string $object
     */
    private function byTheGroup(array|string $object): Delivery
    {
        $body = ['id' => self::GROUP.'#announces/1', 'type' => 'Announce', 'actor' => self::GROUP, 'object' => $object];

        return new Delivery(Address::of('https://remote.example/inbox'), Address::of(self::GROUP), $this->json($body), ['remote.example']);
    }

    /**
     * @param array<array-key, mixed> $activity
     */
    private function delivery(array $activity): Delivery
    {
        return new Delivery(Address::of('https://remote.example/inbox'), Address::of(Federation::LOCAL), $this->json($activity), ['remote.example']);
    }

    /**
     * @param array<array-key, mixed> $document
     */
    private function json(array $document): string
    {
        return json_encode($document, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }
}
