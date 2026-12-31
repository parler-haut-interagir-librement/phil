<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Tests\Unit;

use Phil\DuplicateDetector\Exception\InvalidRecord;
use Phil\DuplicateDetector\Record;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Record::class)]
#[CoversClass(InvalidRecord::class)]
final class RecordTest extends TestCase
{
    public function testItKeepsItsIdentifierAndFields(): void
    {
        $record = new Record('person:7', ['name' => 'Marie Curie', 'email' => null]);

        self::assertSame('person:7', $record->id);
        self::assertSame(['name' => 'Marie Curie', 'email' => null], $record->fields);
        self::assertSame('Marie Curie', $record->value('name'));
        self::assertNull($record->value('email'));
        self::assertNull($record->value('phone'));
    }

    public function testAnIdentifierOf255BytesAndAFieldOf64CharactersAreAccepted(): void
    {
        $field = 'a'.str_repeat('Z9_.-', 12).'abc';
        $record = new Record(str_repeat('é', 127).'x', [$field => 'v']);

        self::assertSame(255, \strlen($record->id));
        self::assertSame(64, \strlen($field));
        self::assertSame('v', $record->value($field));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedIdentifiers(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 256)];
        yield 'not UTF-8' => ["a\xFF"];
        yield 'control' => ["a\nb"];
        yield 'nul' => ["a\x00"];
        yield 'delete' => ["a\x7F"];
        yield 'unit separator' => ["\x1F"];
    }

    #[DataProvider('refusedIdentifiers')]
    public function testAnIdentifierOutOfItsBoundsIsRefused(string $id): void
    {
        $this->expectException(InvalidRecord::class);
        $this->expectExceptionMessageIsOrContains('A record identifier is 1 to 255 bytes of UTF-8 without control characters.');

        new Record($id, []);
    }

    /**
     * @return iterable<string, array{array<array-key, string|null>, string}>
     */
    public static function refusedFields(): iterable
    {
        yield 'number' => [[12 => 'x'], 'got "12"'];
        yield 'starting with a digit' => [['1a' => 'x'], 'got "1a"'];
        yield 'empty' => [['' => 'x'], 'got ""'];
        yield 'space' => [['a b' => 'x'], 'got "a b"'];
        yield 'too long' => [['a'.str_repeat('b', 64) => 'x'], 'got "a'.str_repeat('b', 64).'"'];
        yield 'new line at the end' => [["ab\n" => 'x'], "got \"ab\n\""];
        yield 'leading new line' => [["\nab" => 'x'], "got \"\nab\""];
    }

    /**
     * @param array<array-key, string|null> $fields
     */
    #[DataProvider('refusedFields')]
    public function testAFieldNameOutOfItsBoundsIsRefused(array $fields, string $got): void
    {
        $this->expectException(InvalidRecord::class);
        $this->expectExceptionMessageIsOrContains('A field name is 1 to 64 ASCII letters, digits, "_", "." or "-", starting with a letter; '.$got.'.');

        /** @phpstan-ignore argument.type (the refused shape is the point) */
        new Record('r', $fields);
    }

    public function testAValueThatIsNotUtf8IsRefused(): void
    {
        $this->expectException(InvalidRecord::class);
        $this->expectExceptionMessageIsOrContains('The field "name" of the record "r" is not UTF-8.');

        new Record('r', ['city' => 'Québec', 'name' => "Ren\xE9"]);
    }

    public function testAFieldEmptiedOnPurposeIsNotAMissingOne(): void
    {
        $record = new Record('r', ['email' => null, 'phone' => ' ', 'city' => null], ['email', 'phone', 'note']);

        self::assertSame([true, true, true, false], array_map($record->isCleared(...), ['email', 'phone', 'note', 'city']));
        self::assertNull($record->value('note'));
    }

    public function testAnEmptiedFieldHasNoValue(): void
    {
        $this->expectException(InvalidRecord::class);
        $this->expectExceptionMessageIsOrContains('The field "email" of the record "r" is said to be emptied, and has a value.');

        new Record('r', ['email' => 'a@example.org'], ['email']);
    }

    public function testTheNameOfAnEmptiedFieldIsCheckedToo(): void
    {
        $this->expectException(InvalidRecord::class);
        $this->expectExceptionMessageIsOrContains('got "_email".');

        new Record('r', [], ['_email']);
    }

    public function testTheFieldNameCheck(): void
    {
        self::assertTrue(Record::isFieldName('a'));
        self::assertTrue(Record::isFieldName('Zip_code.2-b'));
        self::assertFalse(Record::isFieldName(7));
        self::assertFalse(Record::isFieldName('_a'));
    }
}
