<?php

declare(strict_types=1);

namespace Phil\UserLists\Tests\Unit;

use Phil\UserLists\Exception\InvalidUserList;
use Phil\UserLists\Identifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

#[CoversClass(Identifier::class)]
#[CoversClass(InvalidUserList::class)]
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
        yield 'an email address' => ['ada@example.com'];
        yield 'a control character' => ["ada\n"];
        yield 'a control character first' => ["\tada"];
        yield 'not UTF-8' => ["ada\xff"];
    }

    #[DataProvider('invalidMembers')]
    public function testAMemberIsRefused(string $member): void
    {
        $this->expectException(InvalidUserList::class);
        $this->expectExceptionMessageIs('A member is a stable identifier of 1 to 191 bytes of printable UTF-8, never an email address.');

        Identifier::member($member);
    }

    public function testAListIsAUlidInBase32(): void
    {
        $ulid = new Ulid()->toBase32();

        self::assertSame($ulid, Identifier::list($ulid));
        self::assertSame('7ZZZZZZZZZZZZZZZZZZZZZZZZZ', Identifier::list('7ZZZZZZZZZZZZZZZZZZZZZZZZZ'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidLists(): iterable
    {
        yield 'empty' => [''];
        yield 'too short' => ['01JF'.str_repeat('Z', 21)];
        yield 'too long' => ['01JF'.str_repeat('Z', 23)];
        yield 'lowercase' => ['01jf'.str_repeat('z', 22)];
        yield 'beyond the largest' => ['8ZZZZZZZZZZZZZZZZZZZZZZZZZ'];
        yield 'with a letter base 32 leaves out' => ['01JF'.str_repeat('Z', 21).'U'];
        yield 'with a line break' => ['01JF'.str_repeat('Z', 22)."\n"];
        yield 'with a prefix' => ['x01JF'.str_repeat('Z', 21)];
        yield 'a UUID' => ['0193a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b'];
    }

    #[DataProvider('invalidLists')]
    public function testAListIsRefused(string $list): void
    {
        $this->expectException(InvalidUserList::class);
        $this->expectExceptionMessageIs('A list is a ULID of 26 characters in uppercase base 32, as the library gives it.');

        Identifier::list($list);
    }
}
