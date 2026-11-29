<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Tests\Unit\Application;

use Phil\CustomFields\Exception\InvalidInput;
use Phil\CustomFields\FieldSet;
use Phil\CustomFieldsBundle\Application\Schema;
use Phil\CustomFieldsBundle\Tests\Fixtures\Courses;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Schema::class)]
final class SchemaTest extends TestCase
{
    public function testTheOwnFieldsAloneWhenNoKitApplies(): void
    {
        $schema = Courses::schema();

        self::assertSame($schema->fields, $schema->fieldSet());
        self::assertSame(['title'], array_keys($schema->fieldSet(['history'])->fields));
    }

    public function testTheKitsOfTheCategoriesAndTheChosenOnes(): void
    {
        $schema = Courses::schema();

        self::assertSame(['title', 'certificate'], array_keys($schema->fieldSet(['safety'])->fields));
        self::assertSame(['title', 'translator'], array_keys($schema->fieldSet([], ['translation'])->fields));
        self::assertSame(['title', 'certificate', 'translator'], array_keys($schema->fieldSet(['safety'], ['translation'])->fields));
    }

    public function testAnUnknownChosenKitIsRefused(): void
    {
        $this->expectException(InvalidInput::class);

        Courses::schema()->fieldSet([], ['nope']);
    }

    public function testTheKitsAreEmptyByDefault(): void
    {
        self::assertSame([], new Schema('learner', new FieldSet())->kits->kits);
    }

    #[DataProvider('names')]
    public function testTheName(string $name, bool $accepted): void
    {
        if (!$accepted) {
            $this->expectException(InvalidInput::class);
            $this->expectExceptionMessageIsOrContains(\sprintf('"%s" is not', $name));
        }

        self::assertSame($name, new Schema($name, new FieldSet())->name);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function names(): iterable
    {
        yield 'letters' => ['course', true];
        yield 'separators' => ['course.v2_draft-a', true];
        yield 'one letter' => ['c', true];
        yield '64 characters' => ['c'.str_repeat('a', 63), true];
        yield '65 characters' => ['c'.str_repeat('a', 64), false];
        yield 'from a digit' => ['2course', false];
        yield 'upper case' => ['Course', false];
        yield 'empty' => ['', false];
        yield 'a slash' => ['course/x', false];
        yield 'a trailing line break' => ["course\n", false];
    }
}
