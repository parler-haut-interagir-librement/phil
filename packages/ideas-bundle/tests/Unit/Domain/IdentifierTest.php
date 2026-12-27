<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Domain;

use Phil\IdeasBundle\Domain\Exception\InvalidIdea;
use Phil\IdeasBundle\Domain\Identifier;
use Phil\IdeasBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
#[CoversClass(InvalidIdea::class)]
final class IdentifierTest extends TestCase
{
    use AssertsThrown;

    public function testAMember(): void
    {
        self::assertSame('ana', Identifier::member('ana'));
        self::assertSame(' ana', Identifier::member(' ana'));
        self::assertSame(str_repeat('é', 95), Identifier::member(str_repeat('é', 95)));
        self::assertSame(str_repeat('a', 191), Identifier::member(str_repeat('a', 191)));
        // A letter whose second byte, read alone, would be a control character.
        self::assertSame('ā', Identifier::member('ā'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badMembers(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['  '];
        yield 'too long' => [str_repeat('a', 192)];
        yield 'not UTF-8' => ["\xff"];
        yield 'control' => ["a\tb"];
        yield 'an address' => ['ana@example.com'];
    }

    #[DataProvider('badMembers')]
    public function testABadMember(string $member): void
    {
        self::assertThrown(InvalidIdea::class, 'A member is a stable identifier of 1 to 191 bytes of printable UTF-8, never an email address.', static fn (): string => Identifier::member($member));
    }

    public function testAMemberNeverEndsWithASpace(): void
    {
        self::assertSame('ann b', Identifier::member('ann b'));
        self::assertThrown(InvalidIdea::class, 'The identifier of a member never ends with a space.', static fn (): string => Identifier::member('ann '));
    }

    public function testAnIdentifier(): void
    {
        self::assertSame('01JKA00000000000000000000A', Identifier::id('01JKA00000000000000000000A', 'idea'));
        self::assertThrown(InvalidIdea::class, 'The idea identifier is a ULID of 26 characters; "01jka00000000000000000000a" is not.', static fn (): string => Identifier::id('01jka00000000000000000000a', 'idea'));
        self::assertThrown(InvalidIdea::class, 'The idea identifier is a ULID of 26 characters; "01JKA00000000000000000000A'."\n".'" is not.', static fn (): string => Identifier::id("01JKA00000000000000000000A\n", 'idea'));
        self::assertThrown(InvalidIdea::class, '"'.str_repeat('a', 40).'" is not.', static fn (): string => Identifier::id(str_repeat('a', 50), 'update'));
        self::assertThrown(InvalidIdea::class, '"'.str_repeat('é', 40).'" is not.', static fn (): string => Identifier::id(str_repeat('é', 50), 'update'));
        self::assertThrown(InvalidIdea::class, 'The update identifier', static fn (): string => Identifier::id('01JKU00000000000000000000A', 'update'));
        self::assertThrown(InvalidIdea::class, 'ULID', static fn (): string => Identifier::id('01JKA0000000000000000000A', 'idea'));
    }

    public function testABoard(): void
    {
        self::assertSame('course:42/week-1.a_b', Identifier::board('course:42/week-1.a_b'));
        self::assertSame(str_repeat('a', 191), Identifier::board(str_repeat('a', 191)));

        foreach (['', '-a', 'a b', str_repeat('a', 192), "a\n"] as $board) {
            self::assertThrown(InvalidIdea::class, 'A board key is 1 to 191 letters, digits, ".", "_", ":", "/" or "-", starting with a letter or a digit.', static fn (): string => Identifier::board($board));
        }
    }

    public function testATitle(): void
    {
        self::assertSame('Ten chars!', Identifier::title('  Ten chars!  '));
        self::assertSame(str_repeat('é', 150), Identifier::title(str_repeat('é', 150)));
        self::assertSame(str_repeat('ā', 10), Identifier::title(str_repeat('ā', 10)));

        foreach (['Nine char', str_repeat('é', 9), str_repeat('a', 151), "Ten chars\non two", "\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff"] as $title) {
            self::assertThrown(InvalidIdea::class, 'An idea title is 10 to 150 characters of printable UTF-8 on one line.', static fn (): string => Identifier::title($title));
        }
    }

    public function testAQuestion(): void
    {
        self::assertSame('?', Identifier::question(' ? '));
        self::assertSame(str_repeat('é', 200), Identifier::question(str_repeat('é', 200)));
        self::assertThrown(InvalidIdea::class, 'A question is 1 to 200 characters of printable UTF-8 on one line.', static fn (): string => Identifier::question(str_repeat('a', 201)));
        self::assertThrown(InvalidIdea::class, 'A question is 1 to 200 characters', static fn (): string => Identifier::question(''));
    }

    public function testATextAndAResponse(): void
    {
        self::assertSame("One\n\ttwo", Identifier::body("  One\r\n\ttwo  "));
        self::assertSame(str_repeat('é', 20_000), Identifier::body(str_repeat('é', 20_000)));
        self::assertSame(str_repeat('é', 5_000), Identifier::response(str_repeat('é', 5_000)));
        self::assertSame("ā\nā", Identifier::body("ā\nā"));
        self::assertThrown(InvalidIdea::class, 'The text of an idea is 1 to 20000 characters of UTF-8, without control characters but line breaks and tabs.', static fn (): string => Identifier::body(str_repeat('a', 20_001)));
        self::assertThrown(InvalidIdea::class, 'A response is 1 to 5000 characters', static fn (): string => Identifier::response(str_repeat('a', 5_001)));
        self::assertThrown(InvalidIdea::class, 'A response is 1 to 5000 characters', static fn (): string => Identifier::response(" \n "));
        self::assertThrown(InvalidIdea::class, 'A response is 1 to 5000 characters', static fn (): string => Identifier::response("a\x07b"));
        self::assertThrown(InvalidIdea::class, 'A response is 1 to 5000 characters', static fn (): string => Identifier::response("a\rb"));
        self::assertThrown(InvalidIdea::class, 'The text of an idea', static fn (): string => Identifier::body("\xff"));
    }

    public function testAPage(): void
    {
        Identifier::page(1, 0);
        Identifier::page(200, 10);

        foreach ([[0, 0], [201, 0], [1, -1]] as [$limit, $offset]) {
            self::assertThrown(InvalidIdea::class, 'A listing returns 1 to 200 rows from an offset of 0 or more.', static fn () => Identifier::page($limit, $offset));
        }
    }
}
