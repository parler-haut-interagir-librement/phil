<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit\Domain;

use Phil\BookmarksBundle\Domain\Exception\InvalidBookmark;
use Phil\BookmarksBundle\Domain\Identifier;
use Phil\BookmarksBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
final class IdentifierTest extends TestCase
{
    use AssertsThrown;

    public function testAMember(): void
    {
        self::assertSame('ana', Identifier::member('ana'));
        self::assertSame('é '.str_repeat('a', 188), Identifier::member('é '.str_repeat('a', 188)));
        self::assertSame("\u{0101}na", Identifier::member("\u{0101}na"));

        foreach (['', '  ', str_repeat('a', 192), "\xFF", "a\nb", 'ana@example.com'] as $member) {
            self::assertThrown(InvalidBookmark::class, 'A member is a stable identifier of 1 to 191 bytes of printable UTF-8, never an email address.', static fn (): string => Identifier::member($member));
        }
    }

    public function testAnIdentifier(): void
    {
        self::assertSame('01JKB00000000000000000000A', Identifier::id('01JKB00000000000000000000A', 'bookmark'));

        foreach (['', '01JKB00000000000000000000', '01JKB00000000000000000000AB', '01jkb00000000000000000000a', '01JKB0000000000000000000IA', "01JKB00000000000000000000A\n"] as $id) {
            self::assertThrown(InvalidBookmark::class, 'The list identifier is a ULID of 26 characters; "', static fn (): string => Identifier::id($id, 'list'));
        }

        self::assertThrown(InvalidBookmark::class, '; "a'.str_repeat('x', 39).'" is not.', static fn (): string => Identifier::id('a'.str_repeat('x', 49), 'list'));
        self::assertThrown(InvalidBookmark::class, '; "'.str_repeat('é', 40).'" is not.', static fn (): string => Identifier::id(str_repeat('é', 50), 'list'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function types(): iterable
    {
        yield 'one letter' => ['a'];
        yield 'punctuation' => ['forum.thread_reply-2'];
        yield 'longest' => [str_repeat('a', 64)];
    }

    #[DataProvider('types')]
    public function testAType(string $type): void
    {
        self::assertSame($type, Identifier::type($type));
    }

    public function testATypeOfAnotherShape(): void
    {
        foreach (['', '1lesson', 'Lesson', 'les:son', 'les son', str_repeat('a', 65), "lesson\n", '.a'] as $type) {
            self::assertThrown(InvalidBookmark::class, 'A target type is 1 to 64 lowercase ASCII letters, digits, ".", "_" or "-", starting with a letter.', static fn (): string => Identifier::type($type));
        }
    }

    public function testATargetIdentifier(): void
    {
        self::assertSame('42', Identifier::targetId('42'));
        self::assertSame('café/ü:1', Identifier::targetId('café/ü:1'));
        self::assertSame("\u{0101}", Identifier::targetId("\u{0101}"));
        self::assertSame(str_repeat('a', 191), Identifier::targetId(str_repeat('a', 191)));

        foreach (['', str_repeat('a', 192), 'a b', "a\tb", "a\u{A0}b", "\xFF", "a\u{200B}b"] as $id) {
            self::assertThrown(InvalidBookmark::class, 'A target identifier is 1 to 191 bytes of printable UTF-8, without spaces.', static fn (): string => Identifier::targetId($id));
        }
    }

    public function testALabel(): void
    {
        self::assertSame('Vectors', Identifier::label('  Vectors '));
        self::assertSame(str_repeat('é', 191), Identifier::label(str_repeat('é', 200)));
        self::assertSame('a b', Identifier::label('a b'));
        self::assertSame("\u{0101}", Identifier::label("\u{0101}"));

        foreach (['', '  ', "a\nb", "\xFF"] as $label) {
            self::assertThrown(InvalidBookmark::class, 'A label is printable UTF-8 on one line, not empty.', static fn (): string => Identifier::label($label));
        }
    }

    public function testANote(): void
    {
        self::assertSame('', Identifier::note('  '));
        self::assertSame("One\nTwo\n\nThree", Identifier::note(" One\r\nTwo\n\nThree\n"));
        self::assertSame(str_repeat('é', 1_000), Identifier::note(str_repeat('é', 1_000)));
        self::assertSame("\u{0101}\n\u{0101}", Identifier::note("\u{0101}\n\u{0101}"));
        self::assertSame("a\nb\n\nc", Identifier::note("a\rb\r\rc"));

        foreach ([str_repeat('a', 1_001), "a\tb", "a\u{0}b", "\xFF"] as $note) {
            self::assertThrown(InvalidBookmark::class, 'A note is at most 1000 characters of printable UTF-8, line breaks allowed.', static fn (): string => Identifier::note($note));
        }
    }

    public function testAListName(): void
    {
        self::assertSame('Exam', Identifier::listName(' Exam '));
        self::assertSame(str_repeat('é', 100), Identifier::listName(str_repeat('é', 100)));
        self::assertSame('éxam', Identifier::nameKey(' ÉXAM '));

        foreach (['', ' ', str_repeat('a', 101), "a\nb", "\xFF"] as $name) {
            self::assertThrown(InvalidBookmark::class, 'A list name is 1 to 100 characters of printable UTF-8 on one line.', static fn (): string => Identifier::listName($name));
            self::assertThrown(InvalidBookmark::class, 'A list name', static fn (): string => Identifier::nameKey($name));
        }
    }

    public function testAPage(): void
    {
        Identifier::page(1, 0);
        Identifier::page(200, 10);

        foreach ([[0, 0], [201, 0], [1, -1]] as [$limit, $offset]) {
            self::assertThrown(InvalidBookmark::class, 'A listing returns 1 to 200 rows from an offset of 0 or more.', static fn () => Identifier::page($limit, $offset));
        }
    }
}
