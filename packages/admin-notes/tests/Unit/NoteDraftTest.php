<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Tests\Unit;

use Phil\AdminNotes\Exception\InvalidNote;
use Phil\AdminNotes\NoteDraft;
use Phil\AdminNotes\Scope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(NoteDraft::class)]
#[CoversClass(InvalidNote::class)]
final class NoteDraftTest extends TestCase
{
    public function testADraftIsAStaffNoteByDefault(): void
    {
        $draft = new NoteDraft('Called.');

        self::assertSame('Called.', $draft->body);
        self::assertSame(Scope::Staff, $draft->scope);
        self::assertSame(['body' => 'Called.', 'scope' => 'staff'], $draft->toArray());
    }

    public function testTheBodyIsTrimmedWithItsLineEndingsMadeLineFeeds(): void
    {
        self::assertSame("One\nTwo\nThree", new NoteDraft("  \n One\r\nTwo\rThree \n ", Scope::Personal)->body);
    }

    public function testTheBodyIsReadAsUtf8NotAsBytes(): void
    {
        // U+2026 is E2 80 A6 in UTF-8: read as bytes, 0x80 would be a control character.
        self::assertSame('Called… twice.', NoteDraft::body('Called… twice.'));
    }

    public function testTheBodyKeepsUpToFiveThousandCharacters(): void
    {
        $body = str_repeat('é', NoteDraft::MAX_BODY_LENGTH);

        self::assertSame($body, NoteDraft::body($body));
        self::assertSame($body, NoteDraft::body(' '.$body.' '));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedBodies(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => [" \n\t "];
        yield 'too long' => [str_repeat('a', NoteDraft::MAX_BODY_LENGTH + 1)];
        yield 'not UTF-8' => ["caf\xE9"];
        yield 'a tab' => ["one\ttwo"];
        yield 'a bell' => ["one\x07"];
        yield 'a zero width joiner, a format character' => ["one\u{200D}two"];
        yield 'a right-to-left override' => ["one\u{202E}two"];
    }

    #[DataProvider('refusedBodies')]
    public function testABodyOutOfBoundsIsRefused(string $body): void
    {
        try {
            NoteDraft::body($body);
            self::fail('A body out of bounds was kept.');
        } catch (InvalidNote $invalidNote) {
            self::assertContains($invalidNote->getMessage(), [
                'The body of a note is UTF-8.',
                'The body of a note is 1 to 5000 characters, without a control character other than a line break.',
            ]);
        }
    }

    public function testTheConstructorChecksTheBody(): void
    {
        $this->expectExceptionObject(InvalidNote::because('The body of a note is UTF-8.'));
        new NoteDraft("\xFF");
    }

    public function testADraftIsReadFromAnArray(): void
    {
        self::assertEquals(new NoteDraft('Called.'), NoteDraft::fromArray(['body' => 'Called.']));
        self::assertEquals(new NoteDraft('Mine.', Scope::Personal), NoteDraft::fromArray(['body' => ' Mine. ', 'scope' => 'personal']));
        self::assertEquals(new NoteDraft('Ours.'), NoteDraft::fromArray(['scope' => 'staff', 'body' => 'Ours.']));
    }

    /**
     * @return iterable<string, array{array<mixed>, string}>
     */
    public static function refusedArrays(): iterable
    {
        yield 'no body' => [[], 'The body of a note is a string.'];
        yield 'a body not a string' => [['body' => 12], 'The body of a note is a string.'];
        yield 'an unknown scope' => [['body' => 'x', 'scope' => 'public'], 'The scope of a note is "staff" or "personal".'];
        yield 'a scope not a string' => [['body' => 'x', 'scope' => true], 'The scope of a note is "staff" or "personal".'];
        yield 'an unknown key' => [['body' => 'x', 'pinned' => true], 'A note has no field "pinned".'];
        yield 'two unknown keys' => [['body' => 'x', 'author' => 'a', 0 => 'b'], 'A note has no field "author", "0".'];
    }

    /**
     * @param array<mixed> $data
     */
    #[DataProvider('refusedArrays')]
    public function testAnArrayOutOfBoundsIsRefused(array $data, string $message): void
    {
        $this->expectExceptionObject(InvalidNote::because($message));
        NoteDraft::fromArray($data);
    }

    public function testADraftReadsBackTheSame(): void
    {
        $draft = NoteDraft::fromArray(['body' => "A\r\nB", 'scope' => 'personal']);

        self::assertSame($draft->toArray(), NoteDraft::fromArray($draft->toArray())->toArray());
    }
}
