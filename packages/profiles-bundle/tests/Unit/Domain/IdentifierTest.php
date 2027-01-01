<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Domain;

use Phil\ProfilesBundle\Domain\Exception\InvalidProfile;
use Phil\ProfilesBundle\Domain\Identifier;
use Phil\ProfilesBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
#[CoversClass(InvalidProfile::class)]
final class IdentifierTest extends TestCase
{
    use AssertsThrown;

    public function testAMemberIsKeptAsGiven(): void
    {
        self::assertSame('member-1', Identifier::member('member-1'));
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
        yield 'not UTF-8' => ["\xFF"];
        yield 'control' => ["a\nb"];
        yield 'email' => ['ana@example.org'];
        yield 'invisible' => ["a\u{FEFF}b"];
    }

    #[DataProvider('badMembers')]
    public function testABadMemberIsRefused(string $member): void
    {
        self::assertThrown(InvalidProfile::class, 'A member is a stable identifier of 1 to 191 bytes', static fn (): string => Identifier::member($member));
    }

    public function testAnId(): void
    {
        self::assertSame('01JKPXFX000000000000000001', Identifier::id('01JKPXFX000000000000000001'));
        self::assertThrown(InvalidProfile::class, 'An identifier is a ULID of 26 characters; "01JKPXFX00000000000000000"', static fn (): string => Identifier::id('01JKPXFX00000000000000000'));
        self::assertThrown(InvalidProfile::class, 'ULID', static fn (): string => Identifier::id("01JKPXFX000000000000000001\n"));
        self::assertThrown(InvalidProfile::class, '"'.str_repeat('x', 40).'"', static fn (): string => Identifier::id(str_repeat('x', 50)));
        self::assertThrown(InvalidProfile::class, '"y'.str_repeat('é', 39).'"', static fn (): string => Identifier::id('y'.str_repeat('é', 50)));
    }

    public function testAFieldName(): void
    {
        self::assertSame('a', Identifier::fieldName('a'));
        self::assertSame('a'.str_repeat('_9', 31).'z', Identifier::fieldName('a'.str_repeat('_9', 31).'z'));
        self::assertThrown(InvalidProfile::class, 'A field name is a lowercase letter then up to 63', static fn (): string => Identifier::fieldName('a'.str_repeat('b', 64)));
        self::assertThrown(InvalidProfile::class, '"'.str_repeat('B', 80).'"', static fn (): string => Identifier::fieldName(str_repeat('B', 90)));
        self::assertThrown(InvalidProfile::class, '"B'.str_repeat('é', 79).'"', static fn (): string => Identifier::fieldName('B'.str_repeat('é', 90)));
        self::assertThrown(InvalidProfile::class, 'field name', static fn (): string => Identifier::fieldName('1a'));
        self::assertThrown(InvalidProfile::class, 'field name', static fn (): string => Identifier::fieldName("a\n"));
    }

    public function testALineIsTrimmed(): void
    {
        self::assertSame('Ana Lopes', Identifier::line('  Ana Lopes ', 9, 'name'));
        self::assertSame('Éloïse', Identifier::line('Éloïse', 6, 'name'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badLines(): iterable
    {
        yield 'blank' => ['  '];
        yield 'too long' => ['abcdefg'];
        yield 'not UTF-8' => ["\xFF"];
        yield 'two lines' => ["a\nb"];
        yield 'tab' => ["a\tb"];
    }

    #[DataProvider('badLines')]
    public function testABadLineIsRefused(string $line): void
    {
        self::assertThrown(InvalidProfile::class, 'A name is 1 to 6 characters of printable UTF-8 on one line.', static fn (): string => Identifier::line($line, 6, 'name'));
    }

    public function testATextKeepsItsLines(): void
    {
        self::assertSame("one\n\ttwo", Identifier::text(" one\r\n\ttwo \n", 8, 'bio'));
        self::assertSame('é', Identifier::text('é', 2, 'bio'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badTexts(): iterable
    {
        yield 'blank' => [" \n "];
        yield 'too many bytes' => ['ééé'];
        yield 'not UTF-8' => ["\xFF"];
        yield 'control' => ["a\x07"];
        yield 'invisible' => ["a\u{FEFF}"];
    }

    #[DataProvider('badTexts')]
    public function testABadTextIsRefused(string $text): void
    {
        self::assertThrown(InvalidProfile::class, 'A bio is 1 to 5 bytes of UTF-8, without control characters but line breaks and tabs.', static fn (): string => Identifier::text($text, 5, 'bio'));
    }

    public function testAKey(): void
    {
        self::assertSame('ana lopes', Identifier::key("ANA \t  Lopes"));
        self::assertSame('éloïse', Identifier::key('ÉLOÏSE'));
        self::assertSame('québec', Identifier::key("QUE\u{0301}BEC"));
    }

    /**
     * U+FB2C becomes three characters once composed: the key is cut to its column.
     */
    public function testAKeyFitsItsColumn(): void
    {
        self::assertSame(255, mb_strlen(Identifier::key(str_repeat("\u{FB2C}", 86))));
        self::assertSame(160, mb_strlen(Identifier::key(str_repeat("\u{FB2C}", 80), 160)));
        self::assertSame(str_repeat('a', 255), Identifier::key(str_repeat('A', 255)));
    }

    public function testAPage(): void
    {
        Identifier::page(1, 0);
        Identifier::page(100, 5);
        self::assertThrown(InvalidProfile::class, 'A listing returns 1 to 100 rows from an offset of 0 or more.', static fn () => Identifier::page(0, 0));
        self::assertThrown(InvalidProfile::class, 'A listing', static fn () => Identifier::page(101, 0));
        self::assertThrown(InvalidProfile::class, 'A listing', static fn () => Identifier::page(1, -1));
    }
}
