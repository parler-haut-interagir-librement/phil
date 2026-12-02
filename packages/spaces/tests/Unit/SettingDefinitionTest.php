<?php

declare(strict_types=1);

namespace Phil\Spaces\Tests\Unit;

use Phil\Spaces\Exception\InvalidModule;
use Phil\Spaces\Exception\InvalidSetting;
use Phil\Spaces\SettingDefinition;
use Phil\Spaces\SettingType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SettingDefinition::class)]
#[CoversClass(SettingType::class)]
#[CoversClass(InvalidModule::class)]
#[CoversClass(InvalidSetting::class)]
final class SettingDefinitionTest extends TestCase
{
    public function testTheBoundsThatATypeDoesNotUseStayAtZero(): void
    {
        foreach ([
            SettingDefinition::boolean('a', true),
            SettingDefinition::text('b', '', 10),
            SettingDefinition::choice('c', 'x', ['x']),
            SettingDefinition::integer('d', 0, 0, 0),
        ] as $setting) {
            if (SettingType::Integer !== $setting->type) {
                self::assertSame(0, $setting->min);
                self::assertSame(0, $setting->max);
            }

            if (SettingType::Text !== $setting->type) {
                self::assertSame(0, $setting->maxLength);
            }
        }
    }

    public function testABooleanAcceptsWhatAFormSends(): void
    {
        $setting = SettingDefinition::boolean('slow_mode', true);

        self::assertSame('slow_mode', $setting->name);
        self::assertSame(SettingType::Boolean, $setting->type);
        self::assertTrue($setting->default);

        foreach ([true, 'true', '1', 1] as $yes) {
            self::assertTrue($setting->check($yes));
        }

        foreach ([false, 'false', '0', 0] as $no) {
            self::assertFalse($setting->check($no));
        }
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function refusedBooleans(): iterable
    {
        yield 'yes' => ['yes'];
        yield 'two' => [2];
        yield 'null' => [null];
        yield 'float' => [1.0];
        yield 'empty' => [''];
    }

    #[DataProvider('refusedBooleans')]
    public function testABooleanRefusesAnythingElse(mixed $value): void
    {
        $this->expectException(InvalidSetting::class);
        $this->expectExceptionMessageIsOrContains('The setting "slow_mode" is a yes or no.');

        SettingDefinition::boolean('slow_mode', false)->check($value);
    }

    public function testAnIntegerStaysWithinItsBounds(): void
    {
        $setting = SettingDefinition::integer('per_page', 20, 5, 100);

        self::assertSame(SettingType::Integer, $setting->type);
        self::assertSame(20, $setting->default);
        self::assertSame(5, $setting->min);
        self::assertSame(100, $setting->max);
        self::assertSame(5, $setting->check(5));
        self::assertSame(100, $setting->check(100));
        self::assertSame(42, $setting->check('42'));
        self::assertSame(-3, SettingDefinition::integer('offset', 0, -10, 10)->check('-3'));
        self::assertSame(0, SettingDefinition::integer('offset', 0, -10, 10)->check('0'));
        self::assertSame(1_000_000_000, SettingDefinition::integer('big', 0, -1_000_000_000, 1_000_000_000)->check('1000000000'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function refusedIntegers(): iterable
    {
        yield 'below' => [4];
        yield 'above' => [101];
        yield 'float' => [20.0];
        yield 'leading zero' => ['020'];
        yield 'decimal' => ['20.5'];
        yield 'spaces' => [' 20'];
        yield 'eleven digits' => ['10000000000'];
        yield 'trailing new line' => ["20\n"];
        yield 'boolean' => [true];
        yield 'text' => ['twenty'];
    }

    #[DataProvider('refusedIntegers')]
    public function testAnIntegerRefusesAnythingElse(mixed $value): void
    {
        $this->expectException(InvalidSetting::class);
        $this->expectExceptionMessageIsOrContains('The setting "per_page" is a whole number from 5 to 100.');

        SettingDefinition::integer('per_page', 20, 5, 100)->check($value);
    }

    public function testAnIntegerMayHaveOneValue(): void
    {
        self::assertSame(7, SettingDefinition::integer('fixed', 7, 7, 7)->check(7));
    }

    /**
     * @return iterable<string, array{int, int, int, string}>
     */
    public static function refusedIntegerDefinitions(): iterable
    {
        yield 'min above max' => [5, 6, 5, 'has bounds 6 to 5'];
        yield 'min too low' => [0, -1_000_000_001, 10, 'has bounds -1000000001 to 10'];
        yield 'max too high' => [0, 0, 1_000_000_001, 'has bounds 0 to 1000000001'];
        yield 'default below' => [4, 5, 10, 'The default 4 of the setting "n" is outside its bounds 5 to 10.'];
        yield 'default above' => [11, 5, 10, 'The default 11 of the setting "n" is outside its bounds 5 to 10.'];
    }

    #[DataProvider('refusedIntegerDefinitions')]
    public function testAnIntegerDefinitionIsChecked(int $default, int $min, int $max, string $message): void
    {
        $this->expectException(InvalidModule::class);
        $this->expectExceptionMessageIsOrContains($message);

        SettingDefinition::integer('n', $default, $min, $max);
    }

    public function testATextHasAMaximumLength(): void
    {
        $setting = SettingDefinition::text('welcome', 'Hi', 5);

        self::assertSame(SettingType::Text, $setting->type);
        self::assertSame(5, $setting->maxLength);
        self::assertSame('Hello', $setting->check('Hello'));
        self::assertSame('ééééé', $setting->check('ééééé'));
        self::assertSame('', $setting->check(''));
        self::assertSame('', SettingDefinition::text('t', '', 10_000)->default);
        self::assertSame('a', SettingDefinition::text('t', 'a', 1)->check('a'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function refusedTexts(): iterable
    {
        yield 'too long' => ['Hello!'];
        yield 'not UTF-8' => ["\xFF"];
        yield 'number' => [5];
    }

    #[DataProvider('refusedTexts')]
    public function testATextRefusesAnythingElse(mixed $value): void
    {
        $this->expectException(InvalidSetting::class);
        $this->expectExceptionMessageIsOrContains('The setting "welcome" is a UTF-8 text of at most 5 characters.');

        SettingDefinition::text('welcome', '', 5)->check($value);
    }

    public function testATextDefinitionIsChecked(): void
    {
        foreach ([0, 10_001] as $length) {
            try {
                SettingDefinition::text('welcome', '', $length);
                self::fail('A maximum length was accepted.');
            } catch (InvalidModule $exception) {
                self::assertSame(\sprintf('The setting "welcome" has a maximum length of %d: it is 1 to 10000 characters.', $length), $exception->getMessage());
            }
        }

        $this->expectException(InvalidModule::class);
        $this->expectExceptionMessageIsOrContains('The default of the setting "welcome" is not UTF-8 of at most 2 characters.');

        SettingDefinition::text('welcome', 'abc', 2);
    }

    public function testAChoiceIsOneOfItsList(): void
    {
        $setting = SettingDefinition::choice('layout', 'list', ['list', 'cards']);

        self::assertSame(SettingType::Choice, $setting->type);
        self::assertSame(['list', 'cards'], $setting->choices);
        self::assertSame('cards', $setting->check('cards'));

        try {
            $setting->check('grid');
            self::fail('A choice was accepted.');
        } catch (InvalidSetting $invalidSetting) {
            self::assertSame('The setting "layout" is one of: list, cards.', $invalidSetting->getMessage());
        }

        $this->expectException(InvalidSetting::class);

        $setting->check(1);
    }

    public function testAChoiceMayOfferSixtyFourValues(): void
    {
        $choices = array_map(static fn (int $i): string => 'c'.$i, range(1, 64));

        self::assertSame('c64', SettingDefinition::choice('many', 'c1', $choices)->check('c64'));
    }

    /**
     * @return iterable<string, array{string, list<string>, string}>
     */
    public static function refusedChoices(): iterable
    {
        yield 'none' => ['a', [], 'The setting "layout" offers 1 to 64 choices.'];
        yield 'too many' => ['c1', array_map(static fn (int $i): string => 'c'.$i, range(1, 65)), 'The setting "layout" offers 1 to 64 choices.'];
        yield 'bad name' => ['A', ['A'], 'The choice "A" is refused'];
        yield 'twice' => ['a', ['a', 'a'], 'The setting "layout" offers a choice twice.'];
        yield 'default elsewhere' => ['c', ['a', 'b'], 'The default "c" of the setting "layout" is not one of its choices.'];
    }

    /**
     * @param list<string> $choices
     */
    #[DataProvider('refusedChoices')]
    public function testAChoiceDefinitionIsChecked(string $default, array $choices, string $message): void
    {
        $this->expectException(InvalidModule::class);
        $this->expectExceptionMessageIsOrContains($message);

        SettingDefinition::choice('layout', $default, $choices);
    }

    public function testTheNameOfEverySettingIsChecked(): void
    {
        foreach ([
            static fn (): SettingDefinition => SettingDefinition::boolean('Bad', true),
            static fn (): SettingDefinition => SettingDefinition::integer('Bad', 1, 0, 2),
            static fn (): SettingDefinition => SettingDefinition::text('Bad', '', 2),
            static fn (): SettingDefinition => SettingDefinition::choice('Bad', 'a', ['a']),
        ] as $build) {
            try {
                $build();
                self::fail('A bad name was accepted.');
            } catch (InvalidModule $exception) {
                self::assertStringStartsWith('The setting "Bad" is refused', $exception->getMessage());
            }
        }
    }
}
