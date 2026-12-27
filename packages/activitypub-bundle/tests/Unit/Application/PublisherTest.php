<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Application;

use DateTimeImmutable;
use InvalidArgumentException;
use Phil\ActivitypubBundle\Application\Outbox;
use Phil\ActivitypubBundle\Application\Publisher;
use Phil\ActivitypubBundle\Domain\Exception\UnknownObject;
use Phil\ActivitypubBundle\Domain\NoteType;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Note;
use Phil\ActivitypubBundle\Domain\ValueObject\PublishedObject;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use Phil\ActivitypubBundle\Tests\Fixtures\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Outbox::class)]
#[CoversClass(PublishedObject::class)]
#[CoversClass(Publisher::class)]
#[CoversClass(UnknownObject::class)]
final class PublisherTest extends TestCase
{
    private const string ID = Federation::LOCAL.'/objects/1';

    private const string EVE = 'https://other.example/users/eve';

    private Site $site;

    protected function setUp(): void
    {
        $this->site = new Site();
        $this->site->followedBy(Federation::REMOTE, 'https://remote.example/users/dan');
    }

    public function testAnAddressIsMadeForAText(): void
    {
        $alice = Site::actor();

        self::assertSame(self::ID, $this->site->publisher->address($alice, '1')->value);
        self::assertSame(Federation::LOCAL.'/objects/'.str_repeat('a', 64), $this->site->publisher->address($alice, str_repeat('a', 64))->value);
        self::assertMatchesRegularExpression('~/objects/[0-9a-f]{32}$~', $this->site->publisher->address($alice)->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'a slash' => ['a/b'];
        yield 'a slash before' => ['/a'];
        yield 'a line break at the end' => ["a\n"];
    }

    #[DataProvider('badKeys')]
    public function testAKeyThatDoesNotFitAnAddressIsRefused(string $key): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(\sprintf('The key "%s" is not 1 to 64 letters, digits, dashes or underscores.', $key)));

        $this->site->publisher->address(Site::actor(), $key);
    }

    public function testAPublicTextReachesTheFollowersAndTheOthersOnce(): void
    {
        $note = $this->note();

        self::assertSame(2, $this->site->publisher->create(Site::actor(), $note, [Federation::remote(self::EVE), Federation::remote()]));
        self::assertSame(['https://remote.example/inbox', 'https://other.example/inbox'], $this->site->inboxes());
        self::assertSame([
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => self::ID.'#create',
            'type' => 'Create',
            'actor' => Federation::LOCAL,
            'object' => $note->toJsonLd(),
            'to' => [Activity::PUBLIC],
            'cc' => [Federation::LOCAL.'/followers'],
        ], $this->site->lastActivity());

        $kept = $this->site->stores->objects->find($note->id);
        self::assertEquals(new PublishedObject($note->id, Address::of(Federation::LOCAL), $note->toJsonLd(), true, Federation::at()), $kept);
    }

    public function testAFollowerOnABlockedServerReceivesNothing(): void
    {
        $this->site->followedBy('https://spam.example/users/x');

        self::assertSame(1, $this->site->publisher->create(Site::actor(), $this->note()));
        self::assertSame(['https://remote.example/inbox'], $this->site->inboxes());
    }

    public function testATextForTheFollowersReachesThemAll(): void
    {
        self::assertSame(1, $this->site->publisher->create(Site::actor(), $this->note(to: [Federation::LOCAL.'/followers'], cc: [])));
        self::assertFalse($this->site->stores->objects->find(Address::of(self::ID))?->public);
    }

    public function testAPrivateTextReachesItsReadersOnly(): void
    {
        $spam = Federation::remote('https://spam.example/users/x');

        self::assertSame(1, $this->site->publisher->create(Site::actor(), $this->note(to: [self::EVE], cc: []), [Federation::remote(self::EVE), $spam]));
        self::assertSame(['https://other.example/users/eve/inbox'], $this->site->inboxes());

        self::assertSame(1, $this->site->publisher->delete(Site::actor(), Address::of(self::ID), [Federation::remote(self::EVE)]));
        self::assertSame(['https://other.example/users/eve/inbox', 'https://other.example/users/eve/inbox'], $this->site->inboxes());
        self::assertSame([self::EVE], $this->site->lastActivity()['to'] ?? null);
    }

    public function testATextIsPublishedOnce(): void
    {
        $this->site->publisher->create(Site::actor(), $this->note());

        $this->expectExceptionObject(new InvalidArgumentException('An object was published at "'.self::ID.'" already.'));

        $this->site->publisher->create(Site::actor(), $this->note());
    }

    public function testAnUpdateKeepsTheDateOfPublication(): void
    {
        $this->site->publisher->create(Site::actor(), $this->note());
        $this->site->clock->modify('+1 hour');

        self::assertSame(2, $this->site->publisher->update(Site::actor(), $this->note('<p>New</p>', published: $this->site->clock->now()), [Federation::remote(self::EVE)]));

        $activity = $this->site->lastActivity();
        self::assertSame('Update', $activity['type'] ?? null);
        self::assertMatchesRegularExpression('~^'.preg_quote(self::ID, '~').'#update-[0-9a-f]{16}$~', \is_string($activity['id'] ?? null) ? $activity['id'] : '');
        self::assertSame([[Activity::PUBLIC], [Federation::LOCAL.'/followers']], [$activity['to'] ?? null, $activity['cc'] ?? null]);
        self::assertIsArray($activity['object'] ?? null);
        self::assertSame(['<p>New</p>', '2026-12-07T12:00:00Z', '2026-12-07T13:00:00Z'], [$activity['object']['content'] ?? null, $activity['object']['published'] ?? null, $activity['object']['updated'] ?? null]);

        $kept = $this->site->stores->objects->find(Address::of(self::ID));
        self::assertSame($activity['object'], $kept?->document);
        self::assertEquals(Federation::at(), $kept->publishedAt);
        self::assertTrue($kept->public);
    }

    public function testTheDateOfAnUpdateMayBeGiven(): void
    {
        $this->site->publisher->create(Site::actor(), $this->note());
        $note = new Note(Address::of(self::ID), Address::of(Federation::LOCAL), NoteType::Note, 'x', Federation::at(), updated: Federation::at('2026-12-09 00:00:00'));
        $this->site->publisher->update(Site::actor(), $note);

        self::assertSame('2026-12-09T00:00:00Z', $this->site->stores->objects->find($note->id)?->document['updated'] ?? null);
    }

    public function testATextDoesNotChangeItsReach(): void
    {
        $this->site->publisher->create(Site::actor(), $this->note());

        $this->expectExceptionObject(new InvalidArgumentException('The text "'.self::ID.'" cannot change from public to private, nor the reverse.'));

        $this->site->publisher->update(Site::actor(), $this->note(to: [self::EVE], cc: []));
    }

    public function testADeletedTextLeavesATombstone(): void
    {
        $id = Address::of(self::ID);
        $this->site->publisher->create(Site::actor(), $this->note());

        self::assertSame(2, $this->site->publisher->delete(Site::actor(), $id, [Federation::remote(self::EVE)]));

        $activity = $this->site->lastActivity();
        self::assertSame(['Delete', ['id' => self::ID, 'type' => 'Tombstone'], [Activity::PUBLIC], [Federation::LOCAL.'/followers']], [$activity['type'] ?? null, $activity['object'] ?? null, $activity['to'] ?? null, $activity['cc'] ?? null]);
        $kept = $this->site->stores->objects->find($id);
        self::assertTrue($kept?->isDeleted());
        self::assertEquals(Federation::at(), $kept->deletedAt);

        $this->expectExceptionObject(UnknownObject::at(self::ID));

        $this->site->publisher->update(Site::actor(), $this->note());
    }

    public function testATextNeverPublishedCannotBeDeleted(): void
    {
        $this->expectExceptionObject(UnknownObject::at(self::ID));

        $this->site->publisher->delete(Site::actor(), Address::of(self::ID));
    }

    public function testATextOfAnotherActorCannotBeDeleted(): void
    {
        $this->site->publisher->create(Site::actor(), $this->note());

        $this->expectExceptionObject(UnknownObject::at(self::ID));

        $this->site->publisher->delete(Site::actor(id: 'https://example.com/actors/carol'), Address::of(self::ID));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function strangers(): iterable
    {
        yield 'another author' => [self::ID, 'https://example.com/actors/carol'];
        yield 'an address of another author' => ['https://example.com/actors/carol/objects/1', Federation::LOCAL];
        yield 'an address outside the objects' => [Federation::LOCAL.'/1', Federation::LOCAL];
    }

    #[DataProvider('strangers')]
    public function testATextMustBeOneOfItsAuthor(string $id, string $author): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(\sprintf('The text "%s" is not one of "%s": take its address from Publisher::address().', $id, Federation::LOCAL)));

        $this->site->publisher->create(Site::actor(), new Note(Address::of($id), Address::of($author), NoteType::Note, 'x', Federation::at()));
    }

    public function testAnUpdateDoesNotChangeTheAuthor(): void
    {
        $this->site->publisher->create(Site::actor(), $this->note());

        $this->expectExceptionObject(new InvalidArgumentException('The text "'.self::ID.'" is not one of "'.Federation::LOCAL.'": take its address from Publisher::address().'));

        $this->site->publisher->update(Site::actor(), new Note(Address::of(self::ID), Address::of('https://example.com/actors/carol'), NoteType::Note, 'x', Federation::at()));
    }

    /**
     * @param list<string>  $to
     * @param ?list<string> $cc
     */
    private function note(string $content = '<p>Hello</p>', array $to = [Activity::PUBLIC], ?array $cc = null, ?DateTimeImmutable $published = null): Note
    {
        return new Note(Address::of(self::ID), Address::of(Federation::LOCAL), NoteType::Note, $content, $published ?? Federation::at(), to: $to, cc: $cc ?? [Federation::LOCAL.'/followers']);
    }
}
