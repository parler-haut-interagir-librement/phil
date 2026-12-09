<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Tests\Unit;

use Phil\AdminNotes\Exception\InvalidNote;
use Phil\AdminNotes\Identifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

#[CoversClass(Identifier::class)]
final class IdentifierTest extends TestCase
{
    public function testAMemberIsAStableIdentifier(): void
    {
        self::assertSame('member-7', Identifier::member('member-7'));
        self::assertSame('Zoé', Identifier::member('Zoé'));
        // U+2026 is E2 80 A6 in UTF-8: read as bytes, 0x80 would be a control character.
        self::assertSame('Ada…', Identifier::member('Ada…'));
        self::assertSame(str_repeat('a', 191), Identifier::member(str_repeat('a', 191)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedMembers(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => [' '];
        yield 'too long' => [str_repeat('a', 192)];
        yield 'not UTF-8' => ["\xFF"];
        yield 'a control character' => ["a\tb"];
        yield 'an email address' => ['ada@example.org'];
    }

    #[DataProvider('refusedMembers')]
    public function testAMemberOutOfBoundsIsRefused(string $member): void
    {
        $this->expectExceptionObject(InvalidNote::because('A member is a stable identifier of 1 to 191 bytes of printable UTF-8, never an email address.'));
        Identifier::member($member);
    }

    public function testANoteIsAUlid(): void
    {
        $ulid = new Ulid()->toBase32();

        self::assertSame($ulid, Identifier::note($ulid));
        self::assertSame('7ZZZZZZZZZZZZZZZZZZZZZZZZZ', Identifier::note('7ZZZZZZZZZZZZZZZZZZZZZZZZZ'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedNotes(): iterable
    {
        yield 'empty' => [''];
        yield 'lowercase' => [strtolower(new Ulid()->toBase32())];
        yield 'too short' => ['01JEXAMP0E000000000000000'];
        yield 'too long' => ['01JEXAMP0E00000000000000000'];
        yield 'past the largest ULID' => ['8ZZZZZZZZZZZZZZZZZZZZZZZZZ'];
        yield 'an L' => ['01JEXAMPLE0000000000000000'];
        yield 'a line break after' => ["01JEXAMP0E0000000000000000\n"];
        yield 'a RFC 4122 form' => ['0193a6c4-0000-7000-8000-000000000000'];
    }

    #[DataProvider('refusedNotes')]
    public function testANoteOutOfBoundsIsRefused(string $note): void
    {
        $this->expectExceptionObject(InvalidNote::because('A note is a ULID of 26 characters in uppercase base 32, as the library gives it.'));
        Identifier::note($note);
    }
}
