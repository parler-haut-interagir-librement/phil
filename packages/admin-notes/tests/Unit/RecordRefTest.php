<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Tests\Unit;

use Phil\AdminNotes\Exception\InvalidNote;
use Phil\AdminNotes\RecordRef;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RecordRef::class)]
final class RecordRefTest extends TestCase
{
    public function testARecordHasATypeAndAnIdentifier(): void
    {
        $record = new RecordRef('support-ticket_2', 'Ticket n° 7');

        self::assertSame('support-ticket_2', $record->type);
        self::assertSame('Ticket n° 7', $record->id);
        self::assertSame('support-ticket_2:Ticket n° 7', $record->key());
    }

    public function testAnIdentifierIsReadAsUtf8NotAsBytes(): void
    {
        // U+2026 is E2 80 A6 in UTF-8: read as bytes, 0x80 would be a control character.
        self::assertSame('Ticket…', new RecordRef('ticket', 'Ticket…')->id);
    }

    public function testRecordsAreEqualByTypeAndIdentifier(): void
    {
        $record = new RecordRef('member', '7');

        self::assertTrue($record->equals(new RecordRef('member', '7')));
        self::assertFalse($record->equals(new RecordRef('member', '8')));
        self::assertFalse($record->equals(new RecordRef('order', '7')));
    }

    public function testTheLongestTypeAndIdentifierAreKept(): void
    {
        $record = new RecordRef('a'.str_repeat('b', 31), str_repeat('x', RecordRef::MAX_ID_LENGTH));

        self::assertSame(32, \strlen($record->type));
        self::assertSame(191, \strlen($record->id));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedTypes(): iterable
    {
        yield 'empty' => [''];
        yield 'starting with a digit' => ['1member'];
        yield 'uppercase' => ['Member'];
        yield 'a colon' => ['member:x'];
        yield 'too long' => ['a'.str_repeat('b', 32)];
        yield 'a line break after' => ["member\n"];
    }

    #[DataProvider('refusedTypes')]
    public function testATypeOutOfBoundsIsRefused(string $type): void
    {
        $this->expectExceptionObject(InvalidNote::because('The type of a record is 1 to 32 lowercase letters, digits, "_" or "-", starting with a letter.'));
        new RecordRef($type, '7');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedIdentifiers(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'too long' => [str_repeat('x', RecordRef::MAX_ID_LENGTH + 1)];
        yield 'not UTF-8' => ["\xFF"];
        yield 'a control character' => ["7\n"];
    }

    #[DataProvider('refusedIdentifiers')]
    public function testAnIdentifierOutOfBoundsIsRefused(string $id): void
    {
        $this->expectExceptionObject(InvalidNote::because('The identifier of a record is 1 to 191 bytes of printable UTF-8.'));
        new RecordRef('member', $id);
    }
}
