<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Domain;

use Phil\GroupsBundle\Domain\Exception\InvalidGroup;
use Phil\GroupsBundle\Domain\Identifier;
use Phil\GroupsBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
#[CoversClass(InvalidGroup::class)]
final class IdentifierTest extends TestCase
{
    use AssertsThrown;

    public function testAMemberIsKeptAsGiven(): void
    {
        self::assertSame('user-42', Identifier::member('user-42'));
        self::assertSame('Élise 7', Identifier::member('Élise 7'));
        self::assertSame(str_repeat('a', 191), Identifier::member(str_repeat('a', 191)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badMembers(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'too long' => [str_repeat('a', 192)];
        yield 'not UTF-8' => ["\xff"];
        yield 'an email' => ['someone@example.org'];
        yield 'a control character' => ["a\tb"];
    }

    #[DataProvider('badMembers')]
    public function testABadMemberIsRefused(string $member): void
    {
        self::assertThrown(InvalidGroup::class, 'A member is a stable identifier of 1 to 191 bytes of printable UTF-8, never an email address.', static fn (): string => Identifier::member($member));
    }

    public function testAnIdentifierIsAUlid(): void
    {
        self::assertSame('01JEXAMPXE0000000000000000', Identifier::id('01JEXAMPXE0000000000000000', 'group'));

        self::assertThrown(InvalidGroup::class, 'A meeting identifier is a ULID of 26 characters; "01jexampxe0000000000000000" is not.', static fn (): string => Identifier::id('01jexampxe0000000000000000', 'meeting'));
    }

    public function testAnIdentifierOfAnotherLengthIsRefused(): void
    {
        $this->expectException(InvalidGroup::class);

        Identifier::id("01JEXAMPXE0000000000000000\n", 'group');
    }

    public function testASlug(): void
    {
        self::assertSame('a', Identifier::slug('a'));
        self::assertSame('chess-club-2', Identifier::slug('chess-club-2'));
        self::assertSame(str_repeat('a', 64), Identifier::slug(str_repeat('a', 64)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badSlugs(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Chess'];
        yield 'a leading hyphen' => ['-chess'];
        yield 'a trailing hyphen' => ['chess-'];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'a new line' => ["chess\n"];
    }

    #[DataProvider('badSlugs')]
    public function testABadSlugIsRefused(string $slug): void
    {
        self::assertThrown(InvalidGroup::class, 'A slug is 1 to 64 lowercase letters, digits or inner "-"', static fn (): string => Identifier::slug($slug));
    }

    public function testALineIsTrimmed(): void
    {
        self::assertSame('Chess club', Identifier::line('  Chess club ', 20, 'name'));
        self::assertSame(str_repeat('é', 20), Identifier::line(str_repeat('é', 20), 20, 'name'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badLines(): iterable
    {
        yield 'empty' => ['  '];
        yield 'too long' => [str_repeat('é', 21)];
        yield 'two lines' => ["a\nb"];
        yield 'not UTF-8' => ["\xff"];
    }

    #[DataProvider('badLines')]
    public function testABadLineIsRefused(string $line): void
    {
        self::assertThrown(InvalidGroup::class, 'A group name is 1 to 20 characters of printable UTF-8 on one line.', static fn (): string => Identifier::line($line, 20, 'group name'));
    }

    public function testADescriptionKeepsItsLines(): void
    {
        self::assertSame("One\nTwo\tthree", Identifier::description(" One\r\nTwo\tthree\n"));
        self::assertSame('', Identifier::description(''));
        self::assertSame(str_repeat('a', 10_000), Identifier::description(str_repeat('a', 10_000)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badDescriptions(): iterable
    {
        yield 'too long' => [str_repeat('a', 10_001)];
        yield 'not UTF-8' => ["\xff"];
        yield 'a control character' => ["a\x07b"];
        yield 'a lone carriage return' => ["a\rb"];
    }

    #[DataProvider('badDescriptions')]
    public function testABadDescriptionIsRefused(string $description): void
    {
        self::assertThrown(InvalidGroup::class, 'A description is at most 10000 bytes of UTF-8', static fn (): string => Identifier::description($description));
    }

    public function testAPage(): void
    {
        $this->expectNotToPerformAssertions();

        Identifier::page(1, 0);
        Identifier::page(200, 5);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function badPages(): iterable
    {
        yield 'no row' => [0, 0];
        yield 'too many rows' => [201, 0];
        yield 'a negative offset' => [10, -1];
    }

    #[DataProvider('badPages')]
    public function testABadPageIsRefused(int $limit, int $offset): void
    {
        self::assertThrown(InvalidGroup::class, 'A listing returns 1 to 200 rows from an offset of 0 or more.', static fn () => Identifier::page($limit, $offset));
    }
}
