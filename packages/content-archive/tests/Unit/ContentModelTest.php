<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Tests\Unit;

use Closure;
use Phil\ContentArchive\ContentModel;
use Phil\ContentArchive\ContentModels;
use Phil\ContentArchive\Exception\InvalidConfiguration;
use Phil\ContentArchive\FieldRule;
use Phil\ContentArchive\FieldType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ContentModel::class)]
#[CoversClass(ContentModels::class)]
#[CoversClass(FieldRule::class)]
#[CoversClass(FieldType::class)]
#[CoversClass(InvalidConfiguration::class)]
final class ContentModelTest extends TestCase
{
    #[DataProvider('values')]
    public function testWhatAFieldAccepts(FieldType $type, mixed $value, bool $accepted): void
    {
        self::assertSame($accepted, $type->accepts($value));
    }

    /**
     * @return iterable<string, array{FieldType, mixed, bool}>
     */
    public static function values(): iterable
    {
        $cases = [
            [FieldType::Text, ['', 'x'], [1, true, null, []]],
            [FieldType::Integer, [0, -3], ['1', 1.0, true]],
            [FieldType::Number, [1, 1.5], ['1.5', \INF, \NAN, true]],
            [FieldType::Boolean, [true, false], [0, 'true']],
            [FieldType::Date, ['2026-12-23', '2028-02-29'], ['2026-02-31', '2026-02-29', '2026-13-01', '2026-1-1', '23-12-2026', "2026-12-23\n", ' 2026-12-23', '2026-12-23T00:00:00Z', 20261223]],
            [FieldType::DateTime, ['2026-12-23T09:30:00-05:00', '2026-12-23T14:30:00Z', '2026-12-23T14:30:00.123456Z', '2026-12-23T14:30:00+14:00', '2026-12-23T14:30:00+05:45'], ['2026-12-23T25:00:00Z', '2026-02-31T10:00:00Z', '2026-12-23T09:30:00', '2026-12-23T09:30Z', '2026-12-23 09:30:00Z', '2026-12-23T09:60:00Z', '2026-12-23T09:30:60Z', '2026-12-23T09:30:00+15:00', '2026-12-23T09:30:00+05:60', "2026-12-23T14:30:00Z\n", ' 2026-12-23T14:30:00Z', '2026-12-23T14:30:00.1234567Z', 1]],
            [FieldType::TextList, [[], ['a', 'b']], [['a' => 'b'], ['a', 1], 'a']],
            [FieldType::Any, [null, 1, 'x', ['a' => []]], []],
        ];

        foreach ($cases as [$type, $yes, $no]) {
            foreach ([[true, $yes], [false, $no]] as [$accepted, $values]) {
                foreach ($values as $position => $value) {
                    yield $type->value.($accepted ? ' takes ' : ' refuses ').$position => [$type, $value, $accepted];
                }
            }
        }
    }

    #[DataProvider('problems')]
    public function testTheProblemOfAValue(FieldRule $rule, mixed $value, ?string $problem): void
    {
        self::assertSame($problem, $rule->problemOf($value));
    }

    /**
     * @return iterable<string, array{FieldRule, mixed, string|null}>
     */
    public static function problems(): iterable
    {
        $required = 'The field "f" is required.';

        yield 'null' => [new FieldRule('f'), null, null];
        yield 'null on a required field' => [new FieldRule('f', required: true), null, $required];
        yield 'an empty text' => [new FieldRule('f'), '', null];
        yield 'an empty text on a required field' => [new FieldRule('f', required: true), '', $required];
        yield 'an empty list on a required field' => [new FieldRule('f', FieldType::TextList, required: true), [], $required];
        yield 'a text on a required field' => [new FieldRule('f', required: true), '0', null];
        yield 'zero on a required field' => [new FieldRule('f', FieldType::Integer, required: true), 0, null];
        yield 'an empty list of any value' => [new FieldRule('f', FieldType::Any, required: true), [], null];
        yield 'another type' => [new FieldRule('f'), 12, 'The field "f" is not of the type "text": "12".'];
        yield 'a boolean for a text' => [new FieldRule('f'), true, 'The field "f" is not of the type "text": "true".'];
        yield 'false for a text' => [new FieldRule('f'), false, 'The field "f" is not of the type "text": "false".'];
        yield 'a list for a text' => [new FieldRule('f'), ['x'], 'The field "f" is not of the type "text".'];
        yield 'a long value is cut' => [new FieldRule('f', FieldType::Date), str_repeat('é', 81), 'The field "f" is not of the type "date": "'.str_repeat('é', 79).'…".'];
        yield 'a value of eighty characters is not' => [new FieldRule('f', FieldType::Date), str_repeat('é', 80), 'The field "f" is not of the type "date": "'.str_repeat('é', 80).'".'];
        yield 'a choice' => [new FieldRule('f', choices: ['a', 'b']), 'b', null];
        yield 'no choice' => [new FieldRule('f', choices: ['a', 'b']), 'c', 'The field "f" does not take this value: "c".'];
        yield 'choices in a list' => [new FieldRule('f', FieldType::TextList, choices: ['a', 'b']), ['a', 'c'], 'The field "f" does not take this value: "c".'];
        yield 'as many characters as allowed' => [new FieldRule('f', maxLength: 3), 'été', null];
        yield 'one character more' => [new FieldRule('f', maxLength: 3), 'étés', 'The field "f" is longer than 3 characters.'];
        yield 'one long text of a list' => [new FieldRule('f', FieldType::TextList, maxLength: 3), ['a', 'étés'], 'The field "f" is longer than 3 characters.'];
    }

    public function testARuleItCannotHold(): void
    {
        self::assertSame(1, new FieldRule('f', maxLength: 1)->maxLength);
        self::assertSame(1_000_000, new FieldRule('f')->maxLength);

        foreach ([
            'The longest text of a field is 1 to 1000000 characters.' => [static fn (): FieldRule => new FieldRule('f', maxLength: 0), static fn (): FieldRule => new FieldRule('f', maxLength: 1_000_001)],
            'Choices are one text or more, for a field of text or a list of texts.' => [static fn (): FieldRule => new FieldRule('f', choices: []), static fn (): FieldRule => new FieldRule('f', FieldType::Integer, choices: ['1'])],
        ] as $message => $rules) {
            foreach ($rules as $rule) {
                try {
                    $rule();
                    self::fail('The rule is taken.');
                } catch (InvalidConfiguration $invalidConfiguration) {
                    self::assertSame($message, $invalidConfiguration->getMessage());
                }
            }
        }

        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIsOrContains('The name of a field');

        new FieldRule('un nom');
    }

    public function testTheTitleOfAnItem(): void
    {
        $model = new ContentModel('page', title: 'nom');

        self::assertSame('Le titre', $model->titleOf(['nom' => " Le\n\t\u{200B}titre\u{0} "]));
        self::assertSame('', $model->titleOf(['title' => 'x']));
        self::assertSame('', $model->titleOf(['nom' => 12]));
        self::assertSame('', $model->titleOf(['nom' => "\xFF"]));
    }

    public function testTheFieldsAModelNames(): void
    {
        $model = new ContentModel('page', title: 'nom', body: 'texte', parent: 'dossier', rules: [new FieldRule('date')], bookkeeping: ['vues']);

        self::assertSame([true, true, true, true, true, false], array_map($model->names(...), ['nom', 'texte', 'dossier', 'date', 'vues', 'title']));
        self::assertTrue($model->isEditorial('nom'));
        self::assertFalse($model->isEditorial('vues'));
        self::assertSame(['date'], array_keys($model->rules));
    }

    #[DataProvider('wrongModels')]
    public function testAModelThatDoesNotHold(Closure $model, string $message): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIsOrContains($message);

        $model();
    }

    /**
     * @return iterable<string, array{Closure, string}>
     */
    public static function wrongModels(): iterable
    {
        yield 'kind' => [static fn (): ContentModel => new ContentModel('Page'), 'A kind is'];
        yield 'title' => [static fn (): ContentModel => new ContentModel('page', title: 'un titre'), 'The name of a field'];
        yield 'body' => [static fn (): ContentModel => new ContentModel('page', body: 'un corps'), 'The name of a field'];
        yield 'parent' => [static fn (): ContentModel => new ContentModel('page', parent: 'un parent'), 'The name of a field'];
        yield 'bookkeeping' => [static fn (): ContentModel => new ContentModel('page', bookkeeping: ['vues', 'des vues']), 'The name of a field'];
        yield 'two rules' => [static fn (): ContentModel => new ContentModel('page', rules: [new FieldRule('a'), new FieldRule('a')]), 'The model of "page" has two rules for the field "a".'];
        yield 'a title that is bookkeeping' => [static fn (): ContentModel => new ContentModel('page', body: null, bookkeeping: ['title']), 'The title and the body are editorial, never bookkeeping.'];
        yield 'a body that is bookkeeping' => [static fn (): ContentModel => new ContentModel('page', bookkeeping: ['body']), 'The title and the body are editorial, never bookkeeping.'];
        yield 'two models' => [static fn (): ContentModels => new ContentModels(new ContentModel('page'), new ContentModel('page')), 'The kind "page" has two models.'];
    }

    public function testAKindWithoutModel(): void
    {
        $page = new ContentModel('page', title: 'nom');
        $models = new ContentModels($page);

        self::assertSame($page, $models->for('page'));
        self::assertEquals(new ContentModel('note', 'title', 'body'), $models->for('note'));
    }
}
