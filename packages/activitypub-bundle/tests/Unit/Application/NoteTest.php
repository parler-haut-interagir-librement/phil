<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\ActivitypubBundle\Application\Event\ActivityReceived;
use Phil\ActivitypubBundle\Application\Event\ReplyReceived;
use Phil\ActivitypubBundle\Application\Replies;
use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\NoteType;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Document;
use Phil\ActivitypubBundle\Domain\ValueObject\Note;
use Phil\ActivitypubBundle\Tests\Fixtures\Dispatcher;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Document::class)]
#[CoversClass(Note::class)]
#[CoversClass(Replies::class)]
#[CoversClass(ReplyReceived::class)]
final class NoteTest extends TestCase
{
    private const string ID = 'https://remote.example/notes/1';

    private const string PAGE = 'https://example.com/articles/1';

    public function testATextIsReadWhole(): void
    {
        $note = $this->read([
            'name' => 'Title',
            'summary' => 'Warning',
            'content' => '<p>Hello</p>',
            'published' => '2026-12-06T07:00:00-05:00',
            'updated' => '2026-12-06T12:30:00.5Z',
            'url' => 'https://remote.example/@bob/1',
            'inReplyTo' => ['id' => self::PAGE],
            'audience' => 'https://remote.example/groups/g',
            'to' => 'as:Public',
            'cc' => [Federation::LOCAL, 42],
            'tag' => [
                ['type' => 'Mention', 'href' => Federation::LOCAL, 'name' => '@alice@example.com'],
                ['type' => 'Mention', 'href' => 'javascript:alert(1)', 'name' => '@x'],
                ['type' => 'Mention', 'href' => 'http://remote.example/users/x', 'name' => '@x'],
                ['type' => 'Hashtag', 'href' => 'https://remote.example/tags/x', 'name' => '#x'],
                ['type' => 'Mention', 'href' => 5, 'name' => '@x'],
                ['type' => 'Mention', 'href' => 'https://remote.example/users/x'],
                'text',
                ['type' => 'Mention', 'href' => 'https://remote.example/users/dan', 'name' => '@dan'],
            ],
        ]);

        self::assertInstanceOf(Note::class, $note);
        self::assertSame([self::ID, Federation::REMOTE, NoteType::Note], [$note->id->value, $note->author->value, $note->type]);
        self::assertSame(['Title', 'Warning', '<p>Hello</p>'], [$note->name, $note->summary, $note->content]);
        self::assertSame(Federation::at('2026-12-06 12:00:00')->getTimestamp(), $note->published->getTimestamp());
        self::assertSame('2026-12-06 12:30:00.500000', $note->updated?->format('Y-m-d H:i:s.u'));
        self::assertSame(['https://remote.example/@bob/1', self::PAGE, 'https://remote.example/groups/g'], [$note->url?->value, $note->inReplyTo?->value, $note->audience?->value]);
        self::assertSame([[Activity::PUBLIC], [Federation::LOCAL]], [$note->to, $note->cc]);
        self::assertSame([Federation::LOCAL => '@alice@example.com', 'https://remote.example/users/dan' => '@dan'], $note->mentions);
        self::assertTrue($note->isPublic());
    }

    public function testWhatATextLeavesOutIsNull(): void
    {
        $note = $this->read(['content' => 5, 'name' => '', 'url' => ['x'], 'audience' => ['x'], 'tag' => 'x']);

        self::assertInstanceOf(Note::class, $note);
        self::assertSame(['', null, null, null, null, null, null], [$note->content, $note->name, $note->summary, $note->url, $note->inReplyTo, $note->audience, $note->updated]);
        self::assertSame([[], [], []], [$note->to, $note->cc, $note->mentions]);
        self::assertEquals(Federation::at(), $note->published);
        self::assertFalse($note->isPublic());
    }

    public function testATitleAndAWarningAreCut(): void
    {
        $note = $this->read(['name' => str_repeat('é', 501), 'summary' => str_repeat('é', 500)]);

        self::assertSame([str_repeat('é', 500), str_repeat('é', 500)], [$note?->name, $note?->summary]);
    }

    public function testATextPublicByItsCopyIsPublic(): void
    {
        self::assertTrue($this->read(['cc' => ['Public']])?->isPublic());
        self::assertFalse($this->read(['cc' => ['public']])?->isPublic());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function notTexts(): iterable
    {
        yield 'a like' => [['type' => 'Like', 'object' => self::ID]];
        yield 'an object by its address' => [['type' => 'Create', 'object' => self::ID]];
        yield 'an object of another type' => [['type' => 'Create', 'object' => ['type' => 'Video', 'id' => self::ID]]];
        yield 'a deleted text' => [['type' => 'Delete', 'object' => ['type' => 'Note', 'id' => self::ID]]];
    }

    /**
     * @param array<string, mixed> $activity
     */
    #[DataProvider('notTexts')]
    public function testWhatIsNotATextIsNull(array $activity): void
    {
        self::assertNull(Note::fromActivity(Activity::fromArray(['id' => 'https://remote.example/a/1', 'actor' => Federation::REMOTE, ...$activity]), Federation::at()));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, InvalidDocument}>
     */
    public static function malformed(): iterable
    {
        yield 'an id of another server' => [['id' => 'https://other.example/notes/1'], InvalidDocument::missing('attributedTo')];
        yield 'another author' => [['attributedTo' => 'https://remote.example/users/eve'], InvalidDocument::missing('attributedTo')];
        yield 'several authors' => [['attributedTo' => [Federation::REMOTE]], InvalidDocument::missing('attributedTo')];
        yield 'no id' => [['id' => null], InvalidDocument::missing('id')];
        yield 'a date in words' => [['published' => 'yesterday'], InvalidDocument::notADate('published')];
        yield 'a date that does not exist' => [['published' => '2026-13-01T00:00:00Z'], InvalidDocument::notADate('published')];
        yield 'a date without its zone' => [['updated' => '2026-12-01T00:00:00'], InvalidDocument::notADate('updated')];
        yield 'a date followed by a line break' => [['updated' => "2026-12-01T00:00:00Z\n"], InvalidDocument::notADate('updated')];
        yield 'a date after something' => [['updated' => 'x2026-12-01T00:00:00Z'], InvalidDocument::notADate('updated')];
        yield 'a date that is a number' => [['updated' => 5], InvalidDocument::notADate('updated')];
        yield 'an address that is a script' => [['url' => 'javascript:alert(1)'], InvalidDocument::notAnAddress('url', 'javascript:alert(1)')];
        yield 'a reply to nothing' => [['inReplyTo' => 5], InvalidDocument::missing('inReplyTo')];
        yield 'an audience that is no address' => [['audience' => 'x'], InvalidDocument::notAnAddress('audience', 'x')];
    }

    /**
     * @param array<string, mixed> $object
     */
    #[DataProvider('malformed')]
    public function testAMalformedTextIsRefused(array $object, InvalidDocument $exception): void
    {
        $this->expectExceptionObject($exception);

        $this->read($object);
    }

    public function testATextIsWritten(): void
    {
        $note = new Note(
            Address::of(self::ID),
            Address::of(Federation::REMOTE),
            NoteType::Article,
            '<p>Hello</p>',
            new DateTimeImmutable('2026-12-07T07:00:00-05:00'),
            'Title',
            'Warning',
            Address::of('https://remote.example/@bob/1'),
            Address::of(self::PAGE),
            Address::of('https://remote.example/groups/g'),
            cc: [Federation::LOCAL],
            mentions: [Federation::LOCAL => '@alice@example.com'],
            locale: 'en',
            updated: new DateTimeImmutable('2026-12-07T08:00:00-05:00'),
        );

        self::assertSame([
            'id' => self::ID,
            'type' => 'Article',
            'attributedTo' => Federation::REMOTE,
            'name' => 'Title',
            'summary' => 'Warning',
            'sensitive' => true,
            'content' => '<p>Hello</p>',
            'contentMap' => ['en' => '<p>Hello</p>'],
            'mediaType' => 'text/html',
            'url' => 'https://remote.example/@bob/1',
            'inReplyTo' => self::PAGE,
            'audience' => 'https://remote.example/groups/g',
            'published' => '2026-12-07T12:00:00Z',
            'updated' => '2026-12-07T13:00:00Z',
            'to' => [Activity::PUBLIC],
            'cc' => [Federation::LOCAL],
            'tag' => [['type' => 'Mention', 'href' => Federation::LOCAL, 'name' => '@alice@example.com']],
        ], $note->toJsonLd());
        self::assertSame(
            ['id', 'type', 'attributedTo', 'content', 'mediaType', 'published', 'to'],
            array_keys(new Note(Address::of(self::ID), Address::of(Federation::REMOTE), NoteType::Note, '', Federation::at())->toJsonLd()),
        );
    }

    public function testAReplyToAPageOfTheSiteIsAnnounced(): void
    {
        $dispatcher = new Dispatcher();
        $replies = new Replies($dispatcher, new MockClock(Federation::at()), ['Example.com']);
        $sender = Federation::remote();

        foreach (['Create', 'Update'] as $type) {
            $replies(new ActivityReceived($this->activity(['inReplyTo' => self::PAGE], $type), $sender, null));
        }

        $replies(new ActivityReceived($this->activity(['inReplyTo' => 'https://other.example/1']), $sender, null));
        $replies(new ActivityReceived($this->activity([]), $sender, null));
        $replies(new ActivityReceived($this->activity(['inReplyTo' => self::PAGE, 'published' => 'x']), $sender, null));
        $replies(new ActivityReceived(Activity::fromArray(['id' => self::ID, 'type' => 'Like', 'actor' => Federation::REMOTE, 'object' => self::PAGE]), $sender, null));

        $events = $dispatcher->events;
        self::assertCount(2, $events);
        self::assertContainsOnlyInstancesOf(ReplyReceived::class, $events);
        [$created, $updated] = $events;
        self::assertSame([self::PAGE, self::ID, $sender, false], [$created->inReplyTo->value, $created->reply->id->value, $created->author, $created->updated]);
        self::assertTrue($updated->updated);
    }

    /**
     * @param array<string, mixed> $object
     */
    private function read(array $object): ?Note
    {
        return Note::fromActivity($this->activity($object), Federation::at());
    }

    /**
     * @param array<string, mixed> $object
     */
    private function activity(array $object, string $type = 'Create'): Activity
    {
        return Activity::fromArray([
            'id' => 'https://remote.example/a/1',
            'type' => $type,
            'actor' => Federation::REMOTE,
            'object' => ['id' => self::ID, 'type' => 'Note', 'attributedTo' => Federation::REMOTE, ...$object],
        ]);
    }
}
