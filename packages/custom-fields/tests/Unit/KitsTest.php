<?php

declare(strict_types=1);

namespace Phil\CustomFields\Tests\Unit;

use Phil\CustomFields\Exception\InvalidDefinition;
use Phil\CustomFields\Exception\InvalidInput;
use Phil\CustomFields\Field;
use Phil\CustomFields\FieldSet;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\Kit;
use Phil\CustomFields\Kits;
use Phil\CustomFields\Relation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Kit::class)]
#[CoversClass(Kits::class)]
final class KitsTest extends TestCase
{
    private Kits $kits;

    protected function setUp(): void
    {
        $this->kits = new Kits([
            new Kit('safety', 'Workplace safety', [new Field('certificate', FieldType::Date, 'Certificate'), new Field('hours', FieldType::Integer, 'Hours')], ['safety', 'health']),
            new Kit('ufc', 'Continuing education', [new Field('units', FieldType::Decimal, 'Units')], ['training']),
            new Kit('extra', 'Extra', [new Field('note', FieldType::Text, 'Note')]),
            new Kit('credit-hours', 'Credit hours', [new Field('credits', FieldType::Formula, 'Credits', formula: 'hours / 10')], ['health']),
        ]);
    }

    public function testTheKitsOfACategoryApplyInOrder(): void
    {
        self::assertSame(['safety', 'ufc', 'extra', 'credit-hours'], array_keys($this->kits->kits));
        self::assertSame(['safety', 'credit-hours'], array_map(static fn (Kit $kit): string => $kit->name, $this->kits->applying(['health', 'courses'])));
        self::assertSame([], $this->kits->applying(['courses']));
        self::assertSame([], $this->kits->applying([]));
        self::assertSame('Workplace safety', $this->kits->kit('safety')->label);
        self::assertTrue($this->kits->kit('safety')->appliesTo(['safety']));
        self::assertFalse($this->kits->kit('extra')->appliesTo(['safety']));
    }

    public function testTheFieldSetOfARecord(): void
    {
        $lessons = new FieldSet([new Field('minutes', FieldType::Integer, 'Minutes')]);
        $set = $this->kits->fieldSet(
            ['health', 'training'],
            [new Field('title', FieldType::Text, 'Title', true)],
            ['extra'],
            [new Relation('lessons', $lessons)],
        );

        self::assertSame(['title', 'certificate', 'hours', 'units', 'note', 'credits'], array_keys($set->fields));
        self::assertSame(['lessons'], array_keys($set->relations));
        self::assertSame(['credits'], $set->formulaOrder);
        self::assertSame(['units'], array_keys($this->kits->fieldSet(['training'])->fields));
        self::assertSame(['units'], array_keys($this->kits->fieldSet(['training'], [], ['ufc'])->fields));
        self::assertSame([], $this->kits->fieldSet([])->fields);
    }

    public function testAnUnknownChosenKitIsRefused(): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIs('There is no kit "missing".');
        $this->kits->fieldSet([], [], ['missing']);
    }

    public function testAKeyBroughtTwiceIsRefused(): void
    {
        try {
            $this->kits->fieldSet(['training'], [new Field('units', FieldType::Integer, 'Units')]);
            self::fail('The field set was built.');
        } catch (InvalidDefinition $invalidDefinition) {
            self::assertSame('The kit "ufc" brings "units", a field the record already has.', $invalidDefinition->getMessage());
            self::assertSame('units', $invalidDefinition->field);
            self::assertSame('ufc', $invalidDefinition->kit);
        }

        $kits = new Kits([
            new Kit('a', 'A', [new Field('x', FieldType::Text, 'X')], ['c']),
            new Kit('b', 'B', [new Field('x', FieldType::Text, 'X')]),
        ]);

        try {
            $kits->fieldSet(['c'], [], ['b']);
            self::fail('The field set was built.');
        } catch (InvalidDefinition $invalidDefinition) {
            self::assertSame('The kits "a" and "b" both bring "x".', $invalidDefinition->getMessage());
            self::assertSame('b', $invalidDefinition->kit);
        }

        self::assertSame(['x'], array_keys($kits->fieldSet(['c'])->fields));
        self::assertSame(['x'], array_keys($kits->fieldSet([], [], ['b'])->fields));
    }

    public function testTheLimitsAreReachable(): void
    {
        $field = [new Field('a', FieldType::Text, 'A')];
        $kit = new Kit(str_repeat('a', 64), str_repeat('é', 255), $field, array_map(strval(...), range(1, 1_000)));

        self::assertCount(1_000, $kit->categories);
        self::assertSame('0a._-', new Kit('0a._-', 'A', $field)->name);
        self::assertSame([str_repeat('c', 255)], new Kit('a', 'A', $field, [str_repeat('c', 255)])->categories);
        self::assertCount(500, new Kit('a', 'A', array_map(static fn (int $i): Field => new Field('f'.$i, FieldType::Text, 'F'), range(1, 500)))->fields);
        self::assertCount(200, new Kits(array_map(static fn (int $i): Kit => new Kit('k'.$i, 'K', $field), range(1, 200)))->kits);
    }

    /**
     * @return iterable<string, array{callable(): mixed, string}>
     */
    public static function provideInvalidKits(): iterable
    {
        $field = [new Field('a', FieldType::Text, 'A')];

        yield 'upper case name' => [static fn (): Kit => new Kit('Safety', 'S', $field), 'A kit name is'];
        yield 'name from a dash' => [static fn (): Kit => new Kit('-a', 'S', $field), 'A kit name is'];
        yield 'long name' => [static fn (): Kit => new Kit(str_repeat('a', 65), 'S', $field), 'A kit name is'];
        yield 'name with a new line' => [static fn (): Kit => new Kit("a\n", 'S', $field), 'A kit name is'];
        yield 'blank label' => [static fn (): Kit => new Kit('a', ' ', $field), 'A kit label is'];
        yield 'long label' => [static fn (): Kit => new Kit('a', str_repeat('a', 256), $field), 'A kit label is'];
        yield 'label not UTF-8' => [static fn (): Kit => new Kit('a', "\xFF", $field), 'A kit label is'];
        yield 'no field' => [static fn (): Kit => new Kit('a', 'A', []), 'from 1 to 500 fields'];
        yield 'too many fields' => [static fn (): Kit => new Kit('a', 'A', array_map(static fn (int $i): Field => new Field('f'.$i, FieldType::Text, 'F'), range(1, 501))), 'from 1 to 500 fields'];
        yield 'too many categories' => [static fn (): Kit => new Kit('a', 'A', $field, array_map(strval(...), range(1, 1_001))), 'at most 1000 categories'];
        yield 'category twice' => [static fn (): Kit => new Kit('a', 'A', $field, ['c', 'c']), 'each once'];
        yield 'empty category' => [static fn (): Kit => new Kit('a', 'A', $field, ['']), 'A category is'];
        yield 'long category' => [static fn (): Kit => new Kit('a', 'A', $field, [str_repeat('c', 256)]), 'A category is'];
        yield 'kit twice' => [static fn (): Kits => new Kits([new Kit('a', 'A', $field), new Kit('a', 'B', $field)]), 'The kit "a" is given twice'];
        yield 'too many kits' => [static fn (): Kits => new Kits(array_map(static fn (int $i): Kit => new Kit('k'.$i, 'K', $field), range(1, 201))), 'at most 200 kits'];
    }

    /**
     * @param callable(): mixed $build
     */
    #[DataProvider('provideInvalidKits')]
    public function testItRefuses(callable $build, string $message): void
    {
        try {
            $build();
            self::fail('The kit was accepted.');
        } catch (InvalidDefinition $invalidDefinition) {
            self::assertStringContainsString($message, $invalidDefinition->getMessage());
            self::assertNull($invalidDefinition->field);
        }
    }

    public function testTheErrorNamesTheKit(): void
    {
        try {
            new Kit('a', '', []);
            self::fail('The kit was accepted.');
        } catch (InvalidDefinition $invalidDefinition) {
            self::assertSame('a', $invalidDefinition->kit);
        }
    }
}
