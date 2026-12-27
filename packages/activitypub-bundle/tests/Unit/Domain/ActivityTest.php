<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Domain;

use Phil\ActivitypubBundle\Domain\ActivityType;
use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Document;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Activity::class)]
#[CoversClass(Document::class)]
#[CoversClass(InvalidDocument::class)]
final class ActivityTest extends TestCase
{
    private const array LIKE = [
        '@context' => 'https://www.w3.org/ns/activitystreams',
        'id' => 'https://remote.example/likes/1',
        'type' => 'Like',
        'actor' => 'https://remote.example/users/bob',
        'object' => 'https://example.com/posts/1',
        'to' => 'https://example.com/actors/alice',
        'cc' => ['https://www.w3.org/ns/activitystreams#Public', 42],
    ];

    public function testAnActivityIsReadFromItsDocument(): void
    {
        $activity = Activity::fromArray(self::LIKE);

        self::assertSame('https://remote.example/likes/1', $activity->id->value);
        self::assertSame(ActivityType::Like, $activity->type);
        self::assertSame('https://remote.example/users/bob', $activity->actor->value);
        self::assertSame('https://example.com/posts/1', $activity->objectId());
        self::assertNull($activity->objectType());
        self::assertSame(['https://example.com/actors/alice'], $activity->to);
        self::assertSame(['https://www.w3.org/ns/activitystreams#Public'], $activity->cc);
        self::assertSame(self::LIKE, $activity->document);
        self::assertTrue($activity->isPublic());
    }

    public function testAnObjectAndAnActorMayBeSentWhole(): void
    {
        $activity = Activity::fromArray([...self::LIKE, 'actor' => ['id' => 'https://remote.example/users/bob'], 'object' => ['id' => 'https://example.com/posts/1', 'type' => 'Note']]);

        self::assertSame('https://remote.example/users/bob', $activity->actor->value);
        self::assertSame('https://example.com/posts/1', $activity->objectId());
        self::assertSame('Note', $activity->objectType());
    }

    public function testAnObjectWithoutIdOrTypeHasNeither(): void
    {
        $activity = Activity::fromArray([...self::LIKE, 'object' => ['id' => 7, 'type' => ['Note']]]);

        self::assertNull($activity->objectId());
        self::assertNull($activity->objectType());
    }

    public function testAnAudienceMayBeMissing(): void
    {
        $document = self::LIKE;
        unset($document['to'], $document['cc']);
        $activity = Activity::fromArray($document);

        self::assertSame([], $activity->to);
        self::assertSame([], $activity->cc);
        self::assertFalse($activity->isPublic());
    }

    public function testAnAudienceKeepsItsAddressesInOrder(): void
    {
        self::assertSame(['https://a.example/x', 'https://b.example/y'], Activity::fromArray([...self::LIKE, 'to' => [null, 'https://a.example/x', 7, 'https://b.example/y']])->to);
    }

    public function testThePublicMayBeAddressedInTo(): void
    {
        self::assertTrue(Activity::fromArray([...self::LIKE, 'to' => [Activity::PUBLIC], 'cc' => []])->isPublic());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refused(): iterable
    {
        yield 'no type' => [['type' => null], 'The document has no valid "type".'];
        yield 'unknown type' => [['type' => 'Move'], 'The type "Move" is not one the bundle handles.'];
        yield 'no object' => [['object' => null], 'The document has no valid "object".'];
        yield 'object of another kind' => [['object' => 7], 'The document has no valid "object".'];
        yield 'no id' => [['id' => null], 'The document has no valid "id".'];
        yield 'actor without id' => [['actor' => ['name' => 'Bob']], 'The document has no valid "actor".'];
        yield 'actor over http' => [['actor' => 'http://remote.example/users/bob'], 'The "actor" of the document, "http://remote.example/users/bob", is not an https address.'];
    }

    /**
     * @param array<string, mixed> $change
     */
    #[DataProvider('refused')]
    public function testAMalformedActivityIsRefused(array $change, string $message): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIsOrContains($message);

        Activity::fromArray([...self::LIKE, ...$change]);
    }

    public function testAnActivityIsWritten(): void
    {
        $activity = Activity::of(Address::of('https://example.com/a/1'), ActivityType::Create, Address::of('https://example.com/actors/alice'), ['type' => 'Note'], [Activity::PUBLIC], ['https://example.com/actors/alice/followers']);

        self::assertSame([
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => 'https://example.com/a/1',
            'type' => 'Create',
            'actor' => 'https://example.com/actors/alice',
            'object' => ['type' => 'Note'],
            'to' => [Activity::PUBLIC],
            'cc' => ['https://example.com/actors/alice/followers'],
        ], $activity->toJsonLd());
        self::assertSame([], $activity->document);
    }

    public function testAnEmptyAudienceIsLeftOut(): void
    {
        $document = Activity::of(Address::of('https://example.com/a/1'), ActivityType::Delete, Address::of('https://example.com/actors/alice'), 'https://example.com/posts/1')->toJsonLd();

        self::assertArrayNotHasKey('to', $document);
        self::assertArrayNotHasKey('cc', $document);
    }

    public function testADocumentIsAJsonObject(): void
    {
        self::assertSame(['a' => 1, 'b' => [2]], Document::decode('{"a":1,"b":[2]}'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notObjects(): iterable
    {
        yield 'not JSON' => ['{'];
        yield 'a list' => ['[1]'];
        yield 'an empty list' => ['[]'];
        yield 'a string' => ['"a"'];
        yield 'too deep' => [str_repeat('{"a":', 32).'1'.str_repeat('}', 32)];
    }

    #[DataProvider('notObjects')]
    public function testADocumentThatIsNotAnObjectIsRefused(string $json): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIsOrContains('The document is not a JSON object.');

        Document::decode($json);
    }

    public function testADocumentAtTheDepthLimitIsRead(): void
    {
        self::assertIsArray(Document::decode(str_repeat('{"a":', 31).'1'.str_repeat('}', 31)));
    }

    public function testAnOptionalAddressMayBeMissing(): void
    {
        self::assertNull(Document::optionalAddress([], 'sharedInbox'));
        self::assertSame('https://a.example/inbox', Document::optionalAddress(['sharedInbox' => 'https://a.example/inbox'], 'sharedInbox')?->value);
    }

    public function testAnOptionalAddressMustBeValidWhenPresent(): void
    {
        $this->expectExceptionMessageIsOrContains('The document has no valid "sharedInbox".');

        Document::optionalAddress(['sharedInbox' => null], 'sharedInbox');
    }
}
