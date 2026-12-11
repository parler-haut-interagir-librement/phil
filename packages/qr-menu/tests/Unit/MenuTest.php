<?php

declare(strict_types=1);

namespace Phil\QrMenu\Tests\Unit;

use Phil\QrMenu\Availability;
use Phil\QrMenu\Exception\InvalidMenu;
use Phil\QrMenu\Exception\UnknownItem;
use Phil\QrMenu\Menu;
use Phil\QrMenu\MenuItem;
use Phil\QrMenu\MenuSection;
use Phil\QrMenu\Variant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Menu::class)]
final class MenuTest extends TestCase
{
    use Prices;

    public function testAMenuWithoutItems(): void
    {
        $menu = new Menu('kiosk', ' The  kiosk ', 'fr-CA');

        self::assertSame('kiosk', $menu->id);
        self::assertSame('The kiosk', $menu->title);
        self::assertSame('fr-CA', $menu->locale);
        self::assertSame([], $menu->sections);
        self::assertSame([], $menu->items());
        self::assertNull($menu->currency());
    }

    public function testItsItemsAreInTheOrderOfTheMenu(): void
    {
        $menu = $this->menu();

        self::assertSame(['tee', 'mug', 'latte', 'tea'], array_map(static fn (MenuItem $item): string => $item->id, $menu->items()));
        self::assertSame('CAD', $menu->currency()?->code);
    }

    public function testTheCurrencyIsThatOfTheFirstItem(): void
    {
        $menu = new Menu('m', 'M', 'fr', [new MenuSection('s', 'S', [new MenuItem('a', 'A', self::eur(100))])]);

        self::assertSame('EUR', $menu->currency()?->code);
    }

    public function testAnItemIsFoundByItsId(): void
    {
        self::assertSame('Latte', $this->menu()->item('latte')->name);
    }

    public function testAnUnknownItemIsRefused(): void
    {
        $this->expectExceptionObject(new UnknownItem('scone'));

        $this->menu()->item('scone');
    }

    public function testAnItemSellsOut(): void
    {
        $menu = $this->menu()->withAvailability('latte', Availability::SoldOut);

        self::assertSame(Availability::SoldOut, $menu->item('latte')->availability);
        self::assertSame(Availability::Available, $menu->item('tea')->availability);
        self::assertSame(['tee', 'mug', 'latte', 'tea'], array_map(static fn (MenuItem $item): string => $item->id, $menu->items()));
        self::assertSame(['shop', 'drinks'], array_map(static fn (MenuSection $section): string => $section->id, $menu->sections));
        self::assertSame('Kiosk', $menu->title);
        self::assertSame('en-CA', $menu->locale);
        self::assertSame(Availability::Available, $this->menu()->item('latte')->availability);
    }

    public function testAVariantSellsOut(): void
    {
        $menu = $this->menu()->withAvailability('tee', Availability::SoldOut, 'xl');

        self::assertSame(Availability::SoldOut, $menu->item('tee')->variant('xl')->availability);
        self::assertSame(Availability::Available, $menu->item('tee')->availability);
    }

    public function testChangingAnUnknownItemIsRefused(): void
    {
        $this->expectExceptionObject(new UnknownItem('scone'));

        $this->menu()->withAvailability('scone', Availability::SoldOut);
    }

    public function testTheListedMenuLeavesOutHiddenItemsVariantsAndEmptySections(): void
    {
        $menu = $this->menu()
            ->withAvailability('mug', Availability::Hidden)
            ->withAvailability('tee', Availability::Hidden, 's')
            ->withAvailability('latte', Availability::Hidden)
            ->withAvailability('tea', Availability::Hidden)
            ->listed();

        self::assertSame(['shop'], array_map(static fn (MenuSection $section): string => $section->id, $menu->sections));
        self::assertSame(['tee'], array_map(static fn (MenuItem $item): string => $item->id, $menu->items()));
        self::assertSame(['xl'], array_map(static fn (Variant $variant): string => $variant->id, $menu->item('tee')->variants));
        self::assertSame('Kiosk', $menu->title);
    }

    public function testTheListedMenuKeepsSoldOutItems(): void
    {
        $menu = $this->menu()->withAvailability('latte', Availability::SoldOut)->listed();

        self::assertSame(['tee', 'mug', 'latte', 'tea'], array_map(static fn (MenuItem $item): string => $item->id, $menu->items()));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function locales(): iterable
    {
        yield 'language' => ['fr'];
        yield 'three letters' => ['haw'];
        yield 'region' => ['en-CA'];
        yield 'script and region' => ['zh-Hant-TW'];
        yield 'variant' => ['de-CH-1996'];
    }

    #[DataProvider('locales')]
    public function testALocaleIsABcp47Tag(string $locale): void
    {
        self::assertSame($locale, new Menu('m', 'M', $locale)->locale);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badLocales(): iterable
    {
        yield 'empty' => [''];
        yield 'upper-case language' => ['FR'];
        yield 'underscore' => ['fr_CA'];
        yield 'one letter' => ['f'];
        yield 'four letters' => ['fren'];
        yield 'short subtag' => ['fr-C'];
        yield 'long subtag' => ['fr-ABCDEFGHI'];
        yield 'trailing line break' => ["fr\n"];
        yield 'leading space' => [' fr'];
    }

    #[DataProvider('badLocales')]
    public function testABadLocaleIsRefused(string $locale): void
    {
        $this->expectExceptionObject(InvalidMenu::because(\sprintf('the locale "%s" is not a BCP 47 tag such as "fr-CA"', $locale)));

        new Menu('m', 'M', $locale);
    }

    public function testItsIdAndTitleAreChecked(): void
    {
        try {
            new Menu('M', 'M', 'fr');
            self::fail('A bad id was kept.');
        } catch (InvalidMenu $invalidMenu) {
            self::assertSame('the id of the menu, "M", is not 1 to 64 lower-case letters, digits, "-" or "_"', $invalidMenu->reason);
        }

        self::assertSame(200, mb_strlen(new Menu('m', str_repeat('é', 200), 'fr')->title));

        $this->expectExceptionObject(InvalidMenu::because('the title of the menu is longer than 200 characters'));

        new Menu('m', str_repeat('é', 201), 'fr');
    }

    public function testAMenuHasAtMostAHundredSections(): void
    {
        $sections = array_map(static fn (int $n): MenuSection => new MenuSection('s'.$n, 'S'), range(1, 101));

        self::assertCount(100, new Menu('m', 'M', 'fr', \array_slice($sections, 0, 100))->sections);

        $this->expectExceptionObject(InvalidMenu::because('the menu has more than 100 sections'));

        new Menu('m', 'M', 'fr', $sections);
    }

    public function testAMenuHasAtMostAThousandItems(): void
    {
        $items = array_map(static fn (int $n): MenuItem => new MenuItem('i'.$n, 'I', self::cad(1)), range(1, 1001));
        $sections = [new MenuSection('a', 'A', \array_slice($items, 0, 500)), new MenuSection('b', 'B', \array_slice($items, 500, 500))];

        self::assertCount(1000, new Menu('m', 'M', 'fr', $sections)->items());

        $this->expectExceptionObject(InvalidMenu::because('the menu has more than 1000 items'));

        new Menu('m', 'M', 'fr', [...$sections, new MenuSection('c', 'C', [$items[1000]])]);
    }

    public function testTwoSectionsMayNotShareAnId(): void
    {
        $this->expectExceptionObject(InvalidMenu::because('the menu has two sections "a"'));

        new Menu('m', 'M', 'fr', [new MenuSection('a', 'A'), new MenuSection('b', 'B'), new MenuSection('a', 'A')]);
    }

    public function testTwoItemsMayNotShareAnIdEvenInTwoSections(): void
    {
        $this->expectExceptionObject(InvalidMenu::because('the menu has two items "tea"'));

        new Menu('m', 'M', 'fr', [
            new MenuSection('a', 'A', [new MenuItem('tea', 'Tea', self::cad(1))]),
            new MenuSection('b', 'B', [new MenuItem('tea', 'Tea', self::cad(1))]),
        ]);
    }

    public function testEveryItemIsPricedInOneCurrency(): void
    {
        $this->expectExceptionObject(InvalidMenu::because('the item "b" is not priced in CAD'));

        new Menu('m', 'M', 'fr', [
            new MenuSection('s', 'S', [new MenuItem('a', 'A', self::cad(1)), new MenuItem('b', 'B', self::eur(1))]),
        ]);
    }

    public function testTheSectionsChange(): void
    {
        $menu = $this->menu()->withSections([new MenuSection('new', 'New')]);

        self::assertSame(['new'], array_map(static fn (MenuSection $section): string => $section->id, $menu->sections));
        self::assertSame('kiosk', $menu->id);
        self::assertSame('Kiosk', $menu->title);
        self::assertSame('en-CA', $menu->locale);
    }

    private function menu(): Menu
    {
        return new Menu('kiosk', 'Kiosk', 'en-CA', [
            new MenuSection('shop', 'Shop', [
                new MenuItem('tee', 'Tee', self::cad(2500), variants: [
                    new Variant('s', 'Small', self::cad(2500)),
                    new Variant('xl', 'XL', self::cad(2800)),
                ]),
                new MenuItem('mug', 'Mug', self::cad(1500)),
            ]),
            new MenuSection('drinks', 'Drinks', [
                new MenuItem('latte', 'Latte', self::cad(450)),
                new MenuItem('tea', 'Tea', self::cad(300)),
            ]),
        ]);
    }
}
