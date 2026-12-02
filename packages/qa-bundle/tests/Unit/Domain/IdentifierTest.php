<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Domain;

use Phil\QaBundle\Domain\Exception\InvalidQa;
use Phil\QaBundle\Domain\Identifier;
use Phil\QaBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
#[CoversClass(InvalidQa::class)]
final class IdentifierTest extends TestCase
{
    use AssertsThrown;

    public function testAMember(): void
    {
        self::assertSame('member-7', Identifier::member('member-7'));
        self::assertSame(str_repeat('é', 95).'a', Identifier::member(str_repeat('é', 95).'a'));
        self::assertSame('Straße', Identifier::member('Straße'), 'The ß ends with a byte that is a control character in Latin-1.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badMembers(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces' => ['   '];
        yield 'email' => ['ana@example.org'];
        yield 'control' => ["ana\n"];
        yield 'too long' => [str_repeat('a', 192)];
        yield 'not UTF-8' => ["\xff"];
    }

    #[DataProvider('badMembers')]
    public function testABadMember(string $member): void
    {
        self::assertThrown(InvalidQa::class, 'A member is a stable identifier of 1 to 191 bytes of printable UTF-8, never an email address.', static fn (): string => Identifier::member($member));
    }

    public function testAnIdentifier(): void
    {
        self::assertSame('01JKQ00000000000000000000A', Identifier::id('01JKQ00000000000000000000A', 'question'));
        self::assertThrown(InvalidQa::class, 'The question identifier is a ULID of 26 characters; "01jkq00000000000000000000a" is not.', static fn (): string => Identifier::id('01jkq00000000000000000000a', 'question'));
        self::assertThrown(InvalidQa::class, 'The answer identifier is a ULID', static fn (): string => Identifier::id('01JKQ00000000000000000000A ', 'answer'));
        self::assertThrown(InvalidQa::class, '"'.str_repeat('x', 40).'" is not.', static fn (): string => Identifier::id(str_repeat('x', 60), 'answer'));
        self::assertThrown(InvalidQa::class, '"'.str_repeat('é', 40).'" is not.', static fn (): string => Identifier::id(str_repeat('é', 60), 'answer'));
        self::assertThrown(InvalidQa::class, 'is a ULID', static fn (): string => Identifier::id('01JKQ0000000000000000000IA', 'answer'));
        self::assertThrown(InvalidQa::class, 'is a ULID', static fn (): string => Identifier::id("01JKQ00000000000000000000A\n", 'answer'));
    }

    public function testASection(): void
    {
        self::assertSame('course:12/unit-3.a_b', Identifier::section('course:12/unit-3.a_b'));
        self::assertSame(str_repeat('a', 191), Identifier::section(str_repeat('a', 191)));

        foreach (['', '-course', 'course 1', str_repeat('a', 192), "course\n", 'cours@'] as $bad) {
            self::assertThrown(InvalidQa::class, 'A section is 1 to 191 letters, digits, ".", "_", ":", "/" or "-", starting with a letter or a digit.', static fn (): string => Identifier::section($bad));
        }
    }

    public function testATitle(): void
    {
        self::assertSame('Ten chars!', Identifier::title('  Ten chars!  '));
        self::assertSame(str_repeat('é', 150), Identifier::title(str_repeat('é', 150)));
        self::assertSame('Straße ok!', Identifier::title('Straße ok!'));

        foreach (['Nine char', 'ééééé', str_repeat('é', 151), "Two\nlines here", "\xff\xfe long enough"] as $bad) {
            self::assertThrown(InvalidQa::class, 'A title is 10 to 150 characters of printable UTF-8 on one line.', static fn (): string => Identifier::title($bad));
        }
    }

    public function testABody(): void
    {
        self::assertSame("Line one\nLine\ttwo", Identifier::body(" Line one\r\nLine\ttwo \n"));
        self::assertSame(str_repeat('é', 30000), Identifier::body(str_repeat('é', 30000)));
        self::assertSame('Straße', Identifier::body('Straße'));

        foreach (['', "  \n ", str_repeat('é', 30001), "bell\x07", "\xff"] as $bad) {
            self::assertThrown(InvalidQa::class, 'A body is 1 to 30000 characters of UTF-8, without control characters but line breaks and tabs.', static fn (): string => Identifier::body($bad));
        }
    }

    public function testAPage(): void
    {
        Identifier::page(1, 0);
        Identifier::page(200, 5);

        foreach ([[0, 0], [201, 0], [10, -1]] as [$limit, $offset]) {
            self::assertThrown(InvalidQa::class, 'A listing returns 1 to 200 rows from an offset of 0 or more.', static fn () => Identifier::page($limit, $offset));
        }
    }
}
