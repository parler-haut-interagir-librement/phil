<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Domain;

use Phil\ClassifiedsBundle\Domain\AdDetails;
use Phil\ClassifiedsBundle\Domain\Category\Categories;
use Phil\ClassifiedsBundle\Domain\Category\CategoriesFactory;
use Phil\ClassifiedsBundle\Domain\Category\Category;
use Phil\ClassifiedsBundle\Domain\Category\Field;
use Phil\ClassifiedsBundle\Domain\Category\RiskNotice;
use Phil\ClassifiedsBundle\Domain\Description;
use Phil\ClassifiedsBundle\Domain\Exception\AdProblem;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidCategory;
use Phil\ClassifiedsBundle\Domain\Price;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\Listings\Criterion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type FieldConfig from CategoriesFactory
 * @phpstan-import-type CategoryConfig from CategoriesFactory
 */
#[CoversClass(Categories::class)]
#[CoversClass(CategoriesFactory::class)]
#[CoversClass(Category::class)]
#[CoversClass(Field::class)]
#[CoversClass(RiskNotice::class)]
#[CoversClass(InvalidCategory::class)]
final class CategoriesTest extends TestCase
{
    use AssertsRefusal;

    /**
     * @param callable(string): mixed $create
     */
    #[DataProvider('keyed')]
    public function testAKeyIsOneToFortyLowercaseCharactersAfterALetter(callable $create): void
    {
        foreach (['a', 'a1', 'for_kids-2', str_repeat('a', 40)] as $key) {
            $create($key);
        }

        foreach (['', '1a', 'A', 'é', 'a__b', 'a-', "a\n", str_repeat('a', 41)] as $key) {
            $this->assertRefused(static fn (): mixed => $create($key), $key);
        }
    }

    /**
     * @return iterable<string, array{callable(string): mixed}>
     */
    public static function keyed(): iterable
    {
        yield 'a category' => [static fn (string $key): Category => Category::of($key, 'Label')];

        yield 'a flag' => [static fn (string $key): Field => Field::flag($key, 'Label')];

        yield 'a number' => [static fn (string $key): Field => Field::number($key, 'Label', 0, 1)];

        yield 'a choice' => [static fn (string $key): Field => Field::choice($key, 'Label', ['a' => 'A'])];
    }

    public function testACategoryHasAtMostTwentyFieldsEachOnce(): void
    {
        $fields = array_map(static fn (int $number): Field => Field::flag('f'.$number, 'Label'), range(1, 21));

        self::assertCount(20, Category::of('games', 'Games', \array_slice($fields, 0, 20))->fields);
        $this->assertRefused(static fn (): Category => Category::of('games', 'Games', $fields));
        $this->assertRefused(static fn (): Category => Category::of('games', 'Games', [$fields[0], $fields[0]]));
    }

    public function testTheMinimumAgeOfACategoryIsBounded(): void
    {
        self::assertSame([null, 0, 120], [Category::of('a', 'A')->minimumAge, Category::of('a', 'A', minimumAge: 0)->minimumAge, Category::of('a', 'A', minimumAge: 120)->minimumAge]);

        foreach ([-1, 121] as $age) {
            $this->assertRefused(static fn (): Category => Category::of('a', 'A', minimumAge: $age));
        }
    }

    public function testACategoryIsDeclaredOnce(): void
    {
        $games = Category::of('games', 'Games');
        $toys = Category::of('toys', 'Toys');

        self::assertSame([$toys, $games], new Categories([$toys, $games])->all());
        self::assertSame($games, new Categories([$toys, $games])->find('games'));
        self::assertNull(new Categories([$toys])->find('games'));
        $this->assertRefused(static fn (): Categories => new Categories([$games, $games]));
    }

    public function testAChoiceNeedsChoicesOfItsOwn(): void
    {
        $this->assertRefused(static fn (): Field => Field::choice('size', 'Size', []));
        $this->assertRefused(static fn (): Field => Field::choice('size', 'Size', ['très grand' => 'XL']));
        self::assertTrue(Field::choice('size', 'Size', [38 => '38'])->takes(['38']));
    }

    public function testANumberRunsFromItsMinimumToItsMaximum(): void
    {
        self::assertTrue(Field::number('players', 'Players', 2, 2)->takes(2));
        $this->assertRefused(static fn (): Field => Field::number('players', 'Players', 3, 2));
    }

    /**
     * @param list<mixed> $taken
     * @param list<mixed> $refused
     */
    #[DataProvider('values')]
    public function testWhatAFieldTakes(Field $field, array $taken, array $refused): void
    {
        foreach ($taken as $value) {
            self::assertTrue($field->takes($value), var_export($value, true));
        }

        foreach ($refused as $value) {
            self::assertFalse($field->takes($value), var_export($value, true));
        }
    }

    /**
     * @return iterable<string, array{Field, list<mixed>, list<mixed>}>
     */
    public static function values(): iterable
    {
        $choices = ['a' => 'A', 'b' => 'B'];

        yield 'one choice' => [Field::choice('f', 'F', $choices), [['a'], ['b']], [[], ['a', 'b'], ['c'], 'a', 1, null, ['x' => 'a'], [1], [['a']]]];

        yield 'several choices' => [Field::choice('f', 'F', $choices, multiple: true), [['a'], ['b', 'a']], [[], ['a', 'c'], ['a', 'a', 'b'], [null]]];

        yield 'a number' => [Field::number('f', 'F', -2, 4), [-2, 0, 4], [-3, 5, '3', 3.0, true, null, [3]]];

        yield 'a flag' => [Field::flag('f', 'F'), [true, false], [0, 1, '1', null, []]];
    }

    public function testWhatASearchAsksOfAField(): void
    {
        $choice = Field::choice('f', 'F', ['a' => 'A', 'b' => 'B']);
        self::assertEquals(Criterion::choice('field.f', ['a']), $choice->wanted('a'));
        self::assertEquals(Criterion::choice('field.f', ['a', 'b']), $choice->wanted(['a', 'b']));

        foreach (['c', [], ['c'], ['x' => 'a'], null, 1, [['a']], ['a', 'a', 'a']] as $refused) {
            self::assertNull($choice->wanted($refused));
        }

        $flag = Field::flag('f', 'F');
        self::assertEquals([Criterion::flag('field.f', true), Criterion::flag('field.f', false)], [$flag->wanted('1'), $flag->wanted('0')]);

        foreach (['', '2', 'true', 1, true, ['1']] as $refused) {
            self::assertNull($flag->wanted($refused));
        }

        $number = Field::number('f', 'F', 0, 10);
        $ranges = ['4' => [4, 4], '2-6' => [2, 6], '-5--2' => [-5, -2], '-5' => [-5, -5], '3-3' => [3, 3], '999999999' => [999_999_999, 999_999_999]];

        foreach ($ranges as $asked => [$min, $max]) {
            self::assertEquals(Criterion::range('field.f', $min, $max), $number->wanted((string) $asked));
        }

        foreach (['', '6-2', '1.5', '1e3', ' 4', "4\n", '4-', '1234567890', '1-1234567890', 4, ['4']] as $refused) {
            self::assertNull($number->wanted($refused));
        }
    }

    public function testAnAdFillsTheFieldsOfItsCategory(): void
    {
        $games = Category::of('games', 'Games', [Field::choice('condition', 'Condition', ['new' => 'New'], required: true), Field::flag('complete', 'Complete'), Field::number('players', 'Players', 1, 8)]);
        $categories = new Categories([$games]);

        self::assertSame($games, $categories->check(self::details('games', ['condition' => ['new'], 'players' => 8])));
        self::assertProblem(AdProblem::UnknownCategory, static fn (): Category => $categories->check(self::details('toys', [])));
        self::assertProblem(AdProblem::UnknownField, static fn (): Category => $categories->check(self::details('games', ['condition' => ['new'], 'colour' => 1])), 'colour');
        self::assertProblem(AdProblem::MissingField, static fn (): Category => $categories->check(self::details('games', ['complete' => true])), 'condition');
        self::assertProblem(AdProblem::InvalidField, static fn (): Category => $categories->check(self::details('games', ['condition' => ['new'], 'players' => 9])), 'players');
    }

    public function testTheListOfRecallsIsInTheLanguageOfThePage(): void
    {
        $notice = RiskNotice::of(['en' => 'https://a.example/en', 'fr_CA' => 'https://a.example/fr-ca', 'fr' => 'https://a.example/fr'], 'recalls.toys');

        self::assertSame('recalls.toys', $notice->text);
        self::assertSame(
            ['https://a.example/en', 'https://a.example/fr-ca', 'https://a.example/fr-ca', 'https://a.example/fr', 'https://a.example/en'],
            array_map($notice->link(...), ['en', 'fr_CA', 'fr-ca', 'fr_FR', 'es']),
        );
        self::assertSame('https://a.example/all', RiskNotice::of(['fr' => 'https://a.example/fr', 'default' => 'https://a.example/all'])->link('es'));
        self::assertSame('https://a.example/fr', RiskNotice::of(['default' => 'https://a.example/all', 'fr' => 'https://a.example/fr'])->link('fr_CA'));
        self::assertNull(RiskNotice::of(['fr' => 'https://a.example/fr'])->text);
    }

    public function testANoticeLinksToAnOfficialListInHttps(): void
    {
        $this->assertRefused(static fn (): RiskNotice => RiskNotice::of([]));
        $this->assertRefused(static fn (): RiskNotice => RiskNotice::of(['en' => 'http://a.example/']));
    }

    public function testTheCategoriesOfTheConfiguration(): void
    {
        $categories = CategoriesFactory::create([
            'games' => self::category(label: 'Board games', minimumAge: 13, fields: [
                'condition' => self::field('choice', label: 'Condition', required: true, multiple: true, choices: ['new' => 'New', 'used' => 'Used']),
                'players' => self::field('number', required: true, min: 1, max: 8),
                'weight' => self::field('number'),
                'complete' => self::field('flag', required: true),
            ]),
            'toys' => self::category(links: ['default' => 'https://a.example/'], text: 'recalls.toys'),
        ]);

        self::assertEquals([
            Category::of('games', 'Board games', [
                Field::choice('condition', 'Condition', ['new' => 'New', 'used' => 'Used'], true, true),
                Field::number('players', 'players', 1, 8, true),
                Field::number('weight', 'weight', 0, \PHP_INT_MAX),
                Field::flag('complete', 'complete', true),
            ], null, 13),
            Category::of('toys', 'toys', [], RiskNotice::of(['default' => 'https://a.example/'], 'recalls.toys')),
        ], $categories->all());
    }

    public function testAMistakeInTheConfigurationIsSaid(): void
    {
        $this->assertRefused(static fn (): Categories => CategoriesFactory::create([12 => self::category()]));
        $this->assertRefused(static fn (): Categories => CategoriesFactory::create(['games' => self::category(fields: [3 => self::field('flag')])]));
        $this->assertRefused(static fn (): Categories => CategoriesFactory::create(['games' => self::category(fields: ['a' => self::field('colour')])]));
        $this->assertRefused(static fn (): Categories => CategoriesFactory::create(['games' => self::category(text: 'A notice without a list')]));
    }

    public function testAFieldHoldsNothingOfTheOtherTypes(): void
    {
        $choice = Field::choice('condition', 'Condition', ['new' => 'New']);
        $number = Field::number('players', 'Players', 1, 8);
        $flag = Field::flag('complete', 'Complete');

        self::assertSame(
            [[false, false, 0, 0], [false, false, 1, 8], [false, false, 0, 0]],
            array_map(static fn (Field $field): array => [$field->required, $field->multiple, $field->min, $field->max], [$choice, $number, $flag]),
        );
    }

    /**
     * @param array<string, list<string>|int|bool> $fields
     */
    private static function details(string $category, array $fields): AdDetails
    {
        return AdDetails::of($category, Description::of('A description.'), Price::free(), $fields);
    }

    /**
     * @param array<array-key, string> $choices
     *
     * @return FieldConfig
     */
    private static function field(string $type, ?string $label = null, bool $required = false, bool $multiple = false, array $choices = [], ?int $min = null, ?int $max = null): array
    {
        return ['type' => $type, 'label' => $label, 'required' => $required, 'multiple' => $multiple, 'choices' => $choices, 'min' => $min, 'max' => $max];
    }

    /**
     * @param array<array-key, FieldConfig> $fields
     * @param array<array-key, string>      $links
     *
     * @return CategoryConfig
     */
    private static function category(?string $label = null, ?int $minimumAge = null, array $fields = [], array $links = [], ?string $text = null): array
    {
        return ['label' => $label, 'minimum_age' => $minimumAge, 'fields' => $fields, 'notice' => ['links' => $links, 'text' => $text]];
    }

    /**
     * @param callable(): mixed $act
     */
    private function assertRefused(callable $act, string $message = ''): void
    {
        try {
            $act();
        } catch (InvalidCategory $invalidCategory) {
            self::assertNotSame('', $invalidCategory->getMessage());

            return;
        }

        self::fail('Nothing was refused. '.$message);
    }
}
