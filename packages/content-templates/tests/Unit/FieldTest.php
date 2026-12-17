<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Tests\Unit;

use Phil\ContentTemplates\Exception\InvalidTemplate;
use Phil\ContentTemplates\Field;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Field::class)]
#[CoversClass(InvalidTemplate::class)]
final class FieldTest extends TestCase
{
    public function testATextField(): void
    {
        $field = Field::text('summary', '  Summary  ', '  What happened?  ', true);

        self::assertSame('summary', $field->name);
        self::assertSame('Summary', $field->label);
        self::assertSame('What happened?', $field->prompt);
        self::assertTrue($field->required);
        self::assertFalse($field->isRows());
        self::assertSame([], $field->columns);
        self::assertNull($field->column('summary'));
    }

    public function testATextFieldIsOptionalWithoutPrompt(): void
    {
        $field = Field::text('place', 'Place');

        self::assertFalse($field->required);
        self::assertSame('', $field->prompt);
    }

    public function testRows(): void
    {
        $decision = Field::text('decision', 'Decision', required: true);
        $owner = Field::text('owner', 'Owner');
        $rows = Field::rows('decisions', 'Decisions', [$decision, $owner], 'One per line', true);

        self::assertTrue($rows->isRows());
        self::assertSame([$decision, $owner], $rows->columns);
        self::assertSame($owner, $rows->column('owner'));
        self::assertNull($rows->column('due'));
        self::assertSame('One per line', $rows->prompt);
        self::assertTrue($rows->required);
        self::assertFalse(Field::rows('a', 'A', [$owner])->required);
    }

    public function testTheBounds(): void
    {
        $name = 'a'.str_repeat('_9', 31).'z';
        self::assertSame($name, Field::text($name, 'x')->name);
        self::assertSame(str_repeat('é', 200), Field::text('a', str_repeat('é', 200))->label);
        self::assertSame(str_repeat('é', 500), Field::text('a', 'A', str_repeat('é', 500))->prompt);

        $columns = array_map(static fn (int $i): Field => Field::text('c'.$i, 'C'), range(1, 16));
        self::assertCount(16, Field::rows('r', 'R', $columns)->columns);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedNames(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => ['a'.str_repeat('b', 64)];
        yield 'starts with a digit' => ['1a'];
        yield 'upper case' => ['Name'];
        yield 'dot' => ['a.b'];
        yield 'dash' => ['a-b'];
        yield 'new line at the end' => ["a\n"];
    }

    #[DataProvider('refusedNames')]
    public function testARefusedNameThrows(string $name): void
    {
        $this->expectException(InvalidTemplate::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The field name "%s" is not 1 to 64 lower-case letters, digits or "_", starting with a letter.', $name));

        Field::text($name, 'Label');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedLabels(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'too long' => [str_repeat('é', 201)];
        yield 'not UTF-8' => ["\xFF"];
    }

    #[DataProvider('refusedLabels')]
    public function testARefusedLabelThrows(string $label): void
    {
        $this->expectException(InvalidTemplate::class);
        $this->expectExceptionMessageIsOrContains('A field label is not 1 to 200 characters of UTF-8.');

        Field::text('a', $label);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedPrompts(): iterable
    {
        yield 'too long' => [str_repeat('é', 501)];
        yield 'not UTF-8' => ["\xFF"];
    }

    #[DataProvider('refusedPrompts')]
    public function testARefusedPromptThrows(string $prompt): void
    {
        $this->expectException(InvalidTemplate::class);
        $this->expectExceptionMessageIsOrContains('A field prompt is longer than 500 characters or is not UTF-8.');

        Field::text('a', 'A', $prompt);
    }

    public function testRowsWithoutColumnThrow(): void
    {
        $this->expectException(InvalidTemplate::class);
        $this->expectExceptionMessageIsOrContains('The rows "r" have no column or more than 16.');

        Field::rows('r', 'R', []);
    }

    public function testRowsWithSeventeenColumnsThrow(): void
    {
        $this->expectException(InvalidTemplate::class);
        $this->expectExceptionMessageIsOrContains('The rows "r" have no column or more than 16.');

        Field::rows('r', 'R', array_map(static fn (int $i): Field => Field::text('c'.$i, 'C'), range(1, 17)));
    }

    public function testRowsInRowsThrow(): void
    {
        $this->expectException(InvalidTemplate::class);
        $this->expectExceptionMessageIsOrContains('The column "inner" of the rows "r" is itself rows.');

        Field::rows('r', 'R', [Field::text('a', 'A'), Field::rows('inner', 'I', [Field::text('b', 'B')])]);
    }

    public function testARepeatedColumnThrows(): void
    {
        $this->expectException(InvalidTemplate::class);
        $this->expectExceptionMessageIsOrContains('The rows "r" repeat the column "a".');

        Field::rows('r', 'R', [Field::text('a', 'A'), Field::text('b', 'B'), Field::text('a', 'Again')]);
    }

    public function testRowsCheckTheirOwnName(): void
    {
        $this->expectException(InvalidTemplate::class);
        $this->expectExceptionMessageIsOrContains('The field name "R" is not');

        Field::rows('R', 'R', [Field::text('a', 'A')]);
    }
}
