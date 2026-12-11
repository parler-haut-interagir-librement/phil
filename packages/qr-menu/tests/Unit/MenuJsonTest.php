<?php

declare(strict_types=1);

namespace Phil\QrMenu\Tests\Unit;

use Phil\QrMenu\Allergen;
use Phil\QrMenu\Availability;
use Phil\QrMenu\Diet;
use Phil\QrMenu\Exception\InvalidMenu;
use Phil\QrMenu\Format\MenuJson;
use Phil\QrMenu\Menu;
use Phil\QrMenu\MenuItem;
use Phil\QrMenu\MenuSection;
use Phil\QrMenu\Variant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(MenuJson::class)]
final class MenuJsonTest extends TestCase
{
    use Prices;

    private const string STORED = '{"id":"kiosk","title":"Kiosk","locale":"en-CA","currency":"CAD","sections":['
        .'{"id":"shop","title":"Shop","description":"Merch/caps","items":[{"id":"tee","name":"Tee","price":"25.00","variants":['
        .'{"id":"s","label":"Small","price":"25.00"},{"id":"xl","label":"XL","price":"28.00","availability":"sold-out"}]}]},'
        .'{"id":"drinks","title":"Drinks","items":[{"id":"latte","name":"Café latte","price":"4.50","description":"Oat or cow",'
        .'"allergens":["gluten","milk"],"diets":["vegetarian","halal"],"availability":"hidden"},{"id":"tea","name":"Tea","price":"3.00"}]}]}';

    public function testAMenuIsWrittenWithoutItsDefaults(): void
    {
        self::assertSame(self::STORED, MenuJson::encode($this->menu()));
    }

    public function testAMenuReadsBackAsItWasWritten(): void
    {
        self::assertEquals($this->menu(), MenuJson::decode(self::STORED));
        self::assertEquals($this->menu(), MenuJson::fromArray(MenuJson::toArray($this->menu())));
    }

    public function testAMenuWithoutItemsHasNoCurrency(): void
    {
        $menu = new Menu('soon', 'Soon', 'fr');

        self::assertSame('{"id":"soon","title":"Soon","locale":"fr","currency":null,"sections":[]}', MenuJson::encode($menu));
        self::assertEquals($menu, MenuJson::decode('{"id":"soon","title":"Soon","locale":"fr","currency":"EUR","sections":[]}'));
    }

    public function testThePricesAreReadToTheirCurrency(): void
    {
        $menu = MenuJson::decode('{"id":"m","title":"M","locale":"ja","currency":"JPY","sections":[{"id":"s","title":"S","items":[{"id":"a","name":"A","price":"1200"}]}]}');

        self::assertSame(1200, $menu->item('a')->price->minorUnits);
        self::assertSame('JPY', $menu->item('a')->price->currency->code);
    }

    public function testATextLargerThanFourMebibytesIsRefusedBeforeItIsParsed(): void
    {
        $this->expectExceptionObject(InvalidMenu::because('the stored menu is larger than 4194304 bytes'));

        MenuJson::decode(str_repeat(' ', 4 * 1024 * 1024 + 1));
    }

    public function testATextOfFourMebibytesIsParsed(): void
    {
        $json = '{"id":"m","title":"M","locale":"fr","currency":null,"sections":[]}';

        self::assertSame('m', MenuJson::decode(str_pad($json, 4 * 1024 * 1024))->id);
    }

    public function testATextThatIsNotJsonIsRefused(): void
    {
        $this->expectExceptionObject(InvalidMenu::because('the stored menu is not JSON: Syntax error'));

        MenuJson::decode('{');
    }

    public function testATextNestedTooDeepIsRefused(): void
    {
        $this->expectExceptionObject(InvalidMenu::because('the stored menu is not JSON: Maximum stack depth exceeded'));

        MenuJson::decode(str_repeat('[', 10).str_repeat(']', 10));
    }

    public function testNineLevelsAreParsed(): void
    {
        $this->expectExceptionObject(InvalidMenu::because('not an object'));

        MenuJson::decode(str_repeat('[', 9).str_repeat(']', 9));
    }

    public function testTheDeepestMenuIsRead(): void
    {
        $json = '{"id":"m","title":"M","locale":"fr","currency":"CAD","sections":[{"id":"s","title":"S","items":[{"id":"a","name":"A","price":"1","variants":[{"id":"v","label":"V","price":"1"}]}]}]}';

        self::assertSame('V', MenuJson::decode($json)->item('a')->variant('v')->label);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalid(): iterable
    {
        $menu = static fn (string $sections, string $currency = '"CAD"'): string => '{"id":"m","title":"M","locale":"fr","currency":'.$currency.',"sections":'.$sections.'}';
        $items = static fn (string $items): string => $menu('[{"id":"s","title":"S","items":'.$items.'}]');
        $item = static fn (string $more): string => $items('[{"id":"a","name":"A","price":"1"'.$more.'}]');

        yield 'an empty list, read as an empty object' => ['[]', 'The menu is invalid: no "id".'];
        yield 'a string' => ['"menu"', 'The menu is invalid: not an object.'];
        yield 'a list of values' => ['[1]', 'The menu is invalid: not an object.'];
        yield 'no id' => ['{"title":"M","locale":"fr","currency":null,"sections":[]}', 'The menu is invalid: no "id".'];
        yield 'no sections' => ['{"id":"m","title":"M","locale":"fr","currency":null}', 'The menu is invalid: no "sections".'];
        yield 'an unknown key' => ['{"id":"m","title":"M","locale":"fr","currency":null,"sections":[],"theme":"dark"}', 'The menu is invalid: an unknown key "theme".'];
        yield 'an id not a string' => ['{"id":1,"title":"M","locale":"fr","currency":null,"sections":[]}', 'The menu is invalid at id: not a string.'];
        yield 'a title not a string' => ['{"id":"m","title":null,"locale":"fr","currency":null,"sections":[]}', 'The menu is invalid at title: not a string.'];
        yield 'a locale not a string' => ['{"id":"m","title":"M","locale":[],"currency":null,"sections":[]}', 'The menu is invalid at locale: not a string.'];
        yield 'a bad locale' => ['{"id":"m","title":"M","locale":"fr_CA","currency":null,"sections":[]}', 'The menu is invalid: the locale "fr_CA" is not a BCP 47 tag such as "fr-CA".'];
        yield 'a currency not a string' => [$menu('[]', '1'), 'The menu is invalid at currency: not a string.'];
        yield 'an unknown currency' => [$menu('[]', '"XYZ"'), 'The menu is invalid at currency: "XYZ" is not an ISO 4217 currency.'];
        yield 'sections not a list' => [$menu('{"a":1}'), 'The menu is invalid at sections: not a list.'];
        yield 'sections a string' => [$menu('"s"'), 'The menu is invalid at sections: not a list.'];
        yield 'a section not an object' => [$menu('["s"]'), 'The menu is invalid at sections[0]: not an object.'];
        yield 'a section without items' => [$menu('[{"id":"s","title":"S"}]'), 'The menu is invalid at sections[0]: no "items".'];
        yield 'a section with an unknown key' => [$menu('[{"id":"s","title":"S","items":[],"icon":"x"}]'), 'The menu is invalid at sections[0]: an unknown key "icon".'];
        yield 'a section id not a string' => [$menu('[{"id":2,"title":"S","items":[]}]'), 'The menu is invalid at sections[0].id: not a string.'];
        yield 'a section title not a string' => [$menu('[{"id":"s","title":2,"items":[]}]'), 'The menu is invalid at sections[0].title: not a string.'];
        yield 'a section description not a string' => [$menu('[{"id":"s","title":"S","items":[],"description":2}]'), 'The menu is invalid at sections[0].description: not a string.'];
        yield 'a bad section id' => [$menu('[{"id":"s","title":"S","items":[]},{"id":"S","title":"S","items":[]}]'), 'The menu is invalid at sections[1]: the id of a section, "S", is not 1 to 64 lower-case letters, digits, "-" or "_".'];
        yield 'two sections with one id' => [$menu('[{"id":"s","title":"S","items":[]},{"id":"s","title":"S","items":[]}]'), 'The menu is invalid: the menu has two sections "s".'];
        yield 'items not a list' => [$items('{"a":{"id":"a"}}'), 'The menu is invalid at sections[0].items: not a list.'];
        yield 'an item not an object' => [$items('[{"id":"a","name":"A","price":"1"},true]'), 'The menu is invalid at sections[0].items[1]: not an object.'];
        yield 'an item without a price' => [$items('[{"id":"a","name":"A"}]'), 'The menu is invalid at sections[0].items[0]: no "price".'];
        yield 'an item with an unknown key' => [$item(',"photo":"a.jpg"'), 'The menu is invalid at sections[0].items[0]: an unknown key "photo".'];
        yield 'an item id not a string' => [$items('[{"id":1,"name":"A","price":"1"}]'), 'The menu is invalid at sections[0].items[0].id: not a string.'];
        yield 'an item name not a string' => [$items('[{"id":"a","name":1,"price":"1"}]'), 'The menu is invalid at sections[0].items[0].name: not a string.'];
        yield 'an item description not a string' => [$item(',"description":1'), 'The menu is invalid at sections[0].items[0].description: not a string.'];
        yield 'a price not a string' => [$items('[{"id":"a","name":"A","price":1.5}]'), 'The menu is invalid at sections[0].items[0].price: not a string.'];
        yield 'a price not a decimal' => [$items('[{"id":"a","name":"A","price":"1,50"}]'), 'The menu is invalid at sections[0].items[0].price: "1,50" is not a decimal amount in CAD.'];
        yield 'a price too precise' => [$items('[{"id":"a","name":"A","price":"1.505"}]'), 'The menu is invalid at sections[0].items[0].price: "1.505" is not a decimal amount in CAD.'];
        yield 'a price without a currency' => [$menu('[{"id":"s","title":"S","items":[{"id":"a","name":"A","price":"1"}]}]', 'null'), "The menu is invalid at sections[0].items[0].price: a price needs the menu's currency."];
        yield 'a negative price' => [$items('[{"id":"a","name":"A","price":"-1"}]'), 'The menu is invalid at sections[0].items[0]: the price of the item "a" is negative.'];
        yield 'an empty name' => [$items('[{"id":"a","name":" ","price":"1"}]'), 'The menu is invalid at sections[0].items[0]: the name of the item "a" is empty.'];
        yield 'allergens not a list' => [$item(',"allergens":"milk"'), 'The menu is invalid at sections[0].items[0].allergens: not a list.'];
        yield 'an allergen not a string' => [$item(',"allergens":["milk",1]'), 'The menu is invalid at sections[0].items[0].allergens[1]: not a string.'];
        yield 'an unknown allergen' => [$item(',"allergens":["milk","cocoa"]'), 'The menu is invalid at sections[0].items[0].allergens[1]: "cocoa" is not an allergen.'];
        yield 'diets not a list' => [$item(',"diets":{"a":"vegan"}'), 'The menu is invalid at sections[0].items[0].diets: not a list.'];
        yield 'an unknown diet' => [$item(',"diets":["keto"]'), 'The menu is invalid at sections[0].items[0].diets[0]: "keto" is not a diet.'];
        yield 'an availability not a string' => [$item(',"availability":true'), 'The menu is invalid at sections[0].items[0].availability: not a string.'];
        yield 'an unknown availability' => [$item(',"availability":"gone"'), 'The menu is invalid at sections[0].items[0].availability: "gone" is not an availability.'];
        yield 'variants not a list' => [$item(',"variants":{"s":{}}'), 'The menu is invalid at sections[0].items[0].variants: not a list.'];
        yield 'a variant not an object' => [$item(',"variants":[1]'), 'The menu is invalid at sections[0].items[0].variants[0]: not an object.'];
        yield 'a variant without a label' => [$item(',"variants":[{"id":"v","price":"1"}]'), 'The menu is invalid at sections[0].items[0].variants[0]: no "label".'];
        yield 'a variant with an unknown key' => [$item(',"variants":[{"id":"v","label":"V","price":"1","sku":"x"}]'), 'The menu is invalid at sections[0].items[0].variants[0]: an unknown key "sku".'];
        yield 'a variant id not a string' => [$item(',"variants":[{"id":1,"label":"V","price":"1"}]'), 'The menu is invalid at sections[0].items[0].variants[0].id: not a string.'];
        yield 'a variant label not a string' => [$item(',"variants":[{"id":"v","label":1,"price":"1"}]'), 'The menu is invalid at sections[0].items[0].variants[0].label: not a string.'];
        yield 'a variant price not a decimal' => [$item(',"variants":[{"id":"v","label":"V","price":"x"}]'), 'The menu is invalid at sections[0].items[0].variants[0].price: "x" is not a decimal amount in CAD.'];
        yield 'an unknown variant availability' => [$item(',"variants":[{"id":"v","label":"V","price":"1","availability":"gone"}]'), 'The menu is invalid at sections[0].items[0].variants[0].availability: "gone" is not an availability.'];
        yield 'a bad variant id' => [$item(',"variants":[{"id":"V","label":"V","price":"1"}]'), 'The menu is invalid at sections[0].items[0].variants[0]: the id of a variant, "V", is not 1 to 64 lower-case letters, digits, "-" or "_".'];
        yield 'two variants with one id' => [$item(',"variants":[{"id":"v","label":"V","price":"1"},{"id":"v","label":"V","price":"1"}]'), 'The menu is invalid at sections[0].items[0]: the item "a" has two variants "v".'];
        yield 'two items with one id' => [$items('[{"id":"a","name":"A","price":"1"},{"id":"a","name":"A","price":"1"}]'), 'The menu is invalid: the menu has two items "a".'];
    }

    #[DataProvider('invalid')]
    public function testAnInvalidMenuIsRefusedWithItsPlace(string $json, string $message): void
    {
        $this->expectException(InvalidMenu::class);
        $this->expectExceptionMessageIs($message);

        MenuJson::decode($json);
    }

    public function testAnEmptyObjectLacksItsKeys(): void
    {
        $this->expectExceptionObject(InvalidMenu::because('no "id"'));

        MenuJson::decode('{}');
    }

    private function menu(): Menu
    {
        return new Menu('kiosk', 'Kiosk', 'en-CA', [
            new MenuSection('shop', 'Shop', [
                new MenuItem('tee', 'Tee', self::cad(2500), variants: [
                    new Variant('s', 'Small', self::cad(2500)),
                    new Variant('xl', 'XL', self::cad(2800), Availability::SoldOut),
                ]),
            ], 'Merch/caps'),
            new MenuSection('drinks', 'Drinks', [
                new MenuItem('latte', 'Café latte', self::cad(450), 'Oat or cow', [Allergen::Milk, Allergen::Gluten], [Diet::Vegetarian, Diet::Halal], Availability::Hidden),
                new MenuItem('tea', 'Tea', self::cad(300)),
            ]),
        ]);
    }
}
