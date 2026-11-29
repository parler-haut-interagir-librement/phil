<?php

declare(strict_types=1);

namespace Phil\FieldLayout\Tests\Unit;

use Phil\FieldLayout\Exception\InvalidLayout;
use Phil\FieldLayout\Names;
use Phil\FieldLayout\Placement;
use Phil\FieldLayout\Tab;
use Phil\FieldLayout\Width;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A tab: its name, its label, its placements and their rows.
 */
#[CoversClass(Tab::class)]
#[CoversClass(Names::class)]
final class TabTest extends TestCase
{
    public function testItKeepsItsPlacements(): void
    {
        $a = new Placement('a');
        $tab = new Tab('general', 'General', [$a]);

        self::assertSame('general', $tab->name);
        self::assertSame('General', $tab->label);
        self::assertSame([$a], $tab->placements);
    }

    public function testItPlacesAtLeastOneField(): void
    {
        $this->expectExceptionObject(InvalidLayout::because('The tab "general" places at least one field.'));

        new Tab('general', 'General', []);
    }

    public function testItIsNamedByAName(): void
    {
        $this->expectException(InvalidLayout::class);
        $this->expectExceptionMessageIsOrContains('A tab is named by');

        new Tab('a b', 'General', [new Placement('a')]);
    }

    public function testItsLabelIsBounded(): void
    {
        $this->expectExceptionObject(InvalidLayout::because('The label of "general" is a text of 1 to 255 characters, or none.'));

        new Tab('general', '', [new Placement('a')]);
    }

    public function testThePlacementsFillRowsOfFourQuarters(): void
    {
        $a = new Placement('a', width: Width::Half);
        $b = new Placement('b', width: Width::Quarter);
        $c = new Placement('c', width: Width::Quarter);
        $d = new Placement('d', width: Width::ThreeQuarters);
        $e = new Placement('e', width: Width::Half);
        $f = new Placement('f');
        $g = new Placement('g', width: Width::Quarter);

        self::assertSame([[$a, $b, $c], [$d], [$e], [$f], [$g]], new Tab('t', 'T', [$a, $b, $c, $d, $e, $f, $g])->rows());
    }

    public function testOneFieldIsOneRow(): void
    {
        $a = new Placement('a', width: Width::Quarter);

        self::assertSame([[$a]], new Tab('t', 'T', [$a])->rows());
    }

    public function testAFullWidthFieldIsFollowedByARowOfItsOwn(): void
    {
        $a = new Placement('a');
        $b = new Placement('b', width: Width::Quarter);

        self::assertSame([[$a], [$b]], new Tab('t', 'T', [$a, $b])->rows());
    }

    public function testAnInvalidNameIsQuotedFromItsFirstCharacter(): void
    {
        $this->expectExceptionObject(InvalidLayout::because(\sprintf('A tab is named by a letter or "_", then up to 63 letters, digits or "_"; "%s" is not.', '1'.str_repeat('a', 79))));

        new Tab('1'.str_repeat('a', 99), 'T', [new Placement('a')]);
    }
}
