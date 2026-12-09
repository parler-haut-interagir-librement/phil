<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Tests\Unit;

use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\Identifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

#[CoversClass(Identifier::class)]
#[CoversClass(InvalidCuratedList::class)]
final class IdentifierTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function validMembers(): iterable
    {
        yield 'a word' => ['ada'];
        yield 'a number' => ['42'];
        yield 'accented' => ['Éloïse'];
        yield 'at the longest' => [str_repeat('a', 191)];
        yield 'with inner spaces' => ['ada lovelace'];
    }

    #[DataProvider('validMembers')]
    public function testAMemberIsKeptAsGiven(string $member): void
    {
        self::assertSame($member, Identifier::member($member));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidMembers(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'too long' => [str_repeat('a', 192)];
        yield 'too long in bytes' => [str_repeat('é', 96)];
        yield 'an email address' => ['ada@example.com'];
        yield 'a line break' => ["ada\nbob"];
        yield 'a zero-width space' => ["ada\u{200B}"];
        yield 'not UTF-8' => ["ada\xff"];
    }

    #[DataProvider('invalidMembers')]
    public function testAMemberIsRefused(string $member): void
    {
        $this->expectException(InvalidCuratedList::class);
        $this->expectExceptionMessageIs('A member is a stable identifier of 1 to 191 bytes of printable UTF-8, never an email address.');

        Identifier::member($member);
    }

    public function testAListAndAnEntryAreUlidsAsTheLibraryGivesThem(): void
    {
        $ulid = new Ulid()->toBase32();

        self::assertSame($ulid, Identifier::list($ulid));
        self::assertSame($ulid, Identifier::entry($ulid));
        self::assertSame('7ZZZZZZZZZZZZZZZZZZZZZZZZZ', Identifier::list('7ZZZZZZZZZZZZZZZZZZZZZZZZZ'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidUlids(): iterable
    {
        yield 'empty' => [''];
        yield 'lowercase' => [strtolower(new Ulid()->toBase32())];
        yield 'too short' => [substr(new Ulid()->toBase32(), 1)];
        yield 'too long' => [new Ulid()->toBase32().'0'];
        yield 'beyond the largest' => ['8ZZZZZZZZZZZZZZZZZZZZZZZZZ'];
        yield 'with an I' => ['01ARZ3NDEKTSV4RRFFQ69G5FAI'];
        yield 'with a line break after' => [new Ulid()->toBase32()."\n"];
        yield 'a UUID' => ['0190d4f7-0000-7000-8000-000000000000'];
    }

    #[DataProvider('invalidUlids')]
    public function testAListIsRefused(string $list): void
    {
        $this->expectException(InvalidCuratedList::class);
        $this->expectExceptionMessageIs('A list is a ULID of 26 characters in uppercase base 32, as the library gives it.');

        Identifier::list($list);
    }

    #[DataProvider('invalidUlids')]
    public function testAnEntryIsRefused(string $entry): void
    {
        $this->expectException(InvalidCuratedList::class);
        $this->expectExceptionMessageIs('An entry is a ULID of 26 characters in uppercase base 32, as the library gives it.');

        Identifier::entry($entry);
    }
}
