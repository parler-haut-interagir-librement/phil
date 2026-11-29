<?php

declare(strict_types=1);

namespace Phil\FieldLayout\Tests\Unit;

use Phil\FieldLayout\Exception\InvalidLayout;
use Phil\FieldLayout\Names;
use Phil\FieldLayout\Placement;
use Phil\FieldLayout\Width;
use Phil\FormLogic\JsonLogic\JsonLogicReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A placement: its handle, its texts, what its conditions read, its definition and its prefixed copy.
 */
#[CoversClass(Placement::class)]
#[CoversClass(Names::class)]
#[CoversClass(InvalidLayout::class)]
final class PlacementTest extends TestCase
{
    public function testTheHandleDefaultsToTheField(): void
    {
        $placement = new Placement('title');

        self::assertSame('title', $placement->field);
        self::assertSame('title', $placement->handle);
        self::assertSame(Width::Full, $placement->width);
        self::assertNull($placement->label);
        self::assertFalse($placement->alwaysSave);
        self::assertSame(['field' => 'title'], $placement->toArray());
        self::assertSame([], $placement->reads());
    }

    public function testEverySettingIsKeptAndWritten(): void
    {
        $reader = new JsonLogicReader();
        $placement = new Placement(
            'price',
            'member_price',
            Width::Half,
            'Member price',
            'Before taxes.',
            'Rounded to the cent.',
            'Shown to members.',
            $reader->parse(['var' => 'is_member']),
            $reader->parse(['==' => [['var' => 'role.name'], 'staff']]),
            true,
        );

        self::assertSame([
            'field' => 'price',
            'handle' => 'member_price',
            'width' => 2,
            'label' => 'Member price',
            'instructions' => 'Before taxes.',
            'tip' => 'Rounded to the cent.',
            'warning' => 'Shown to members.',
            'visible_when' => ['var' => 'is_member'],
            'editable_when' => ['==' => [['var' => 'role.name'], 'staff']],
            'always_save' => true,
        ], $placement->toArray());
        self::assertSame(['is_member', 'role'], $placement->reads());
    }

    public function testAConditionOfNullIsWrittenAsNull(): void
    {
        $placement = new Placement('a', visibleWhen: new JsonLogicReader()->parse(null));

        self::assertSame(['field' => 'a', 'visible_when' => null], $placement->toArray());
    }

    public function testANameReadTwiceIsListedOnce(): void
    {
        $reader = new JsonLogicReader();
        $placement = new Placement('a', visibleWhen: $reader->parse(['and' => [['var' => 'b'], ['var' => 'b.c']]]), editableWhen: $reader->parse(['missing' => ['b', 'd']]));

        self::assertSame(['b', 'd'], $placement->reads());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badNames(): iterable
    {
        yield 'empty' => [''];
        yield 'a digit first' => ['1a'];
        yield 'a dot' => ['a.b'];
        yield 'a dash' => ['a-b'];
        yield 'a space after' => ["a\n"];
        yield 'too long' => [str_repeat('a', 65)];
    }

    #[DataProvider('badNames')]
    public function testAFieldIsNamedByAName(string $name): void
    {
        $this->expectException(InvalidLayout::class);
        $this->expectExceptionMessageIsOrContains('A field is named by a letter or "_", then up to 63 letters, digits or "_"');

        new Placement($name);
    }

    #[DataProvider('badNames')]
    public function testAHandleIsNamedByAName(string $name): void
    {
        $this->expectException(InvalidLayout::class);
        $this->expectExceptionMessageIsOrContains('A handle is named by');

        new Placement('a', $name);
    }

    public function testALongNameIsQuotedByItsFirstEightyCharacters(): void
    {
        $this->expectExceptionObject(InvalidLayout::because(\sprintf('A field is named by a letter or "_", then up to 63 letters, digits or "_"; "%s" is not.', str_repeat('é', 80))));

        new Placement(str_repeat('é', 100));
    }

    public function testTheLongestNameIsAccepted(): void
    {
        $name = '_'.str_repeat('a9', 31).'Z';

        self::assertSame($name, new Placement($name)->handle);
    }

    /**
     * @return iterable<string, array{string, string|null, string|null, string|null, string|null}>
     */
    public static function badTexts(): iterable
    {
        yield 'an empty label' => ['label', '', null, null, null];
        yield 'a blank label' => ['label', '  ', null, null, null];
        yield 'a long label' => ['label', str_repeat('é', 256), null, null, null];
        yield 'empty instructions' => ['instructions', null, '', null, null];
        yield 'long instructions' => ['instructions', null, str_repeat('é', 2001), null, null];
        yield 'a long tip' => ['tip', null, null, str_repeat('é', 2001), null];
        yield 'a long warning' => ['warning', null, null, null, str_repeat('é', 2001)];
    }

    #[DataProvider('badTexts')]
    public function testTheTextsAreBounded(string $what, ?string $label, ?string $instructions, ?string $tip, ?string $warning): void
    {
        try {
            new Placement('a', 'b', label: $label, instructions: $instructions, tip: $tip, warning: $warning);
            self::fail('The text is accepted.');
        } catch (InvalidLayout $invalidLayout) {
            self::assertSame(\sprintf('The %s of "b" is a text of 1 to %d characters, or none.', $what, 'label' === $what ? 255 : 2000), $invalidLayout->getMessage());
            self::assertSame('b', $invalidLayout->handle);
        }
    }

    public function testTheLongestTextsAreAccepted(): void
    {
        $placement = new Placement('a', label: str_repeat('é', 255), instructions: str_repeat('é', 2000), tip: 'x', warning: str_repeat('é', 2000));

        self::assertSame(255, mb_strlen((string) $placement->label));
    }

    public function testAPrefixedPlacementRenamesTheHandlesOfItsSet(): void
    {
        $reader = new JsonLogicReader();
        $placement = new Placement(
            'city',
            width: Width::Quarter,
            label: 'City',
            instructions: 'i',
            tip: 't',
            warning: 'w',
            visibleWhen: $reader->parse(['and' => [['var' => 'street'], ['var' => ['country.code', ['var' => 'street']]], ['var' => 'is_staff'], ['in' => [['var' => 'street'], ['street', 'x']]]]]),
            editableWhen: $reader->parse(['or' => [['missing' => ['street', 'is_staff']], ['missing_some' => [1, ['country', 'other']]]]]),
            alwaysSave: true,
        );

        $prefixed = $placement->prefixed('billing_', ['street' => true, 'country' => true, 'city' => true]);

        self::assertSame([
            'field' => 'city',
            'handle' => 'billing_city',
            'width' => 1,
            'label' => 'City',
            'instructions' => 'i',
            'tip' => 't',
            'warning' => 'w',
            'visible_when' => ['and' => [['var' => 'billing_street'], ['var' => ['billing_country.code', ['var' => 'billing_street']]], ['var' => 'is_staff'], ['in' => [['var' => 'billing_street'], ['street', 'x']]]]],
            'editable_when' => ['or' => [['missing' => ['billing_street', 'is_staff']], ['missing_some' => [1, ['billing_country', 'other']]]]],
            'always_save' => true,
        ], $prefixed->toArray());
    }

    public function testAPrefixedPlacementWithoutConditionsKeepsNone(): void
    {
        $prefixed = new Placement('city', 'town')->prefixed('p_', ['town' => true]);

        self::assertSame(['field' => 'city', 'handle' => 'p_town'], $prefixed->toArray());
    }

    public function testAPrefixTooLongForAVariableIsRefused(): void
    {
        $placement = new Placement('a', visibleWhen: new JsonLogicReader()->parse(['var' => 'b.'.str_repeat('c', 60)]));

        try {
            $placement->prefixed(str_repeat('p', 4), ['b' => true]);
            $placement->prefixed(str_repeat('p', 64), ['b' => true]);
            self::fail('The prefix is accepted.');
        } catch (InvalidLayout $invalidLayout) {
            self::assertStringStartsWith(\sprintf('A condition of "a" cannot be prefixed by "%s": A variable', str_repeat('p', 64)), $invalidLayout->getMessage());
            self::assertSame(str_repeat('p', 64).'a', $invalidLayout->handle);
            self::assertNotNull($invalidLayout->getPrevious());
        }
    }

    public function testItsExceptionsCarryNoCode(): void
    {
        self::assertSame(0, InvalidLayout::because('reason')->getCode());
    }
}
