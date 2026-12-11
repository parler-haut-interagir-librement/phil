<?php

declare(strict_types=1);

namespace Phil\QrMenu\Tests\Unit;

use Phil\QrMenu\Exception\InvalidMenu;
use Phil\QrMenu\MenuItem;
use Phil\QrMenu\MenuSection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MenuSection::class)]
final class MenuSectionTest extends TestCase
{
    use Prices;

    public function testASectionKeepsItsItems(): void
    {
        $latte = new MenuItem('latte', 'Latte', self::cad(450));
        $section = new MenuSection('drinks', ' Hot  drinks ', [$latte], " Made\nto order ");

        self::assertSame('drinks', $section->id);
        self::assertSame('Hot drinks', $section->title);
        self::assertSame('Made to order', $section->description);
        self::assertSame([$latte], $section->items);
        self::assertSame('', new MenuSection('drinks', 'Drinks')->description);
        self::assertSame([], new MenuSection('drinks', 'Drinks')->items);
    }

    public function testItsItemsChange(): void
    {
        $tea = new MenuItem('tea', 'Tea', self::cad(300));
        $section = new MenuSection('drinks', 'Drinks', [], 'Hot')->withItems([$tea]);

        self::assertSame([$tea], $section->items);
        self::assertSame('drinks', $section->id);
        self::assertSame('Drinks', $section->title);
        self::assertSame('Hot', $section->description);
    }

    public function testItsTextsHaveAMaximum(): void
    {
        self::assertSame(200, mb_strlen(new MenuSection('a', str_repeat('é', 200), [], str_repeat('é', 1000))->title));

        try {
            new MenuSection('a', str_repeat('é', 201));
            self::fail('A title too long was kept.');
        } catch (InvalidMenu $invalidMenu) {
            self::assertSame('the title of the section "a" is longer than 200 characters', $invalidMenu->reason);
        }

        $this->expectExceptionObject(InvalidMenu::because('the description of the section "a" is longer than 1000 characters'));

        new MenuSection('a', 'A', [], str_repeat('é', 1001));
    }

    public function testItsIdIsChecked(): void
    {
        $this->expectExceptionObject(InvalidMenu::because('the id of a section, "", is not 1 to 64 lower-case letters, digits, "-" or "_"'));

        new MenuSection('', 'Drinks');
    }
}
