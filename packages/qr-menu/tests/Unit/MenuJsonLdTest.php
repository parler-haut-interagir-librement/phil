<?php

declare(strict_types=1);

namespace Phil\QrMenu\Tests\Unit;

use Phil\QrMenu\Availability;
use Phil\QrMenu\Diet;
use Phil\QrMenu\JsonLd\MenuJsonLd;
use Phil\QrMenu\Menu;
use Phil\QrMenu\MenuItem;
use Phil\QrMenu\MenuSection;
use Phil\QrMenu\Variant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MenuJsonLd::class)]
final class MenuJsonLdTest extends TestCase
{
    use Prices;

    public function testTheMenuAsSchemaOrgReadsIt(): void
    {
        self::assertSame([
            '@context' => 'https://schema.org',
            '@type' => 'Menu',
            'name' => 'Kiosk',
            'inLanguage' => 'en-CA',
            'url' => 'https://menu.example.com/m/0123456789abcdef',
            'hasMenuSection' => [
                [
                    '@type' => 'MenuSection',
                    'name' => 'Shop',
                    'description' => 'Merch',
                    'hasMenuItem' => [
                        [
                            '@type' => 'MenuItem',
                            'name' => 'Tee',
                            'offers' => [
                                ['@type' => 'Offer', 'name' => 'Small', 'price' => '25.00', 'priceCurrency' => 'CAD', 'availability' => 'https://schema.org/InStock'],
                                ['@type' => 'Offer', 'name' => 'XL', 'price' => '28.00', 'priceCurrency' => 'CAD', 'availability' => 'https://schema.org/SoldOut'],
                            ],
                        ],
                    ],
                ],
                [
                    '@type' => 'MenuSection',
                    'name' => 'Drinks',
                    'hasMenuItem' => [
                        [
                            '@type' => 'MenuItem',
                            'name' => 'Latte',
                            'description' => 'Oat or cow',
                            'offers' => ['@type' => 'Offer', 'price' => '4.50', 'priceCurrency' => 'CAD', 'availability' => 'https://schema.org/InStock'],
                            'suitableForDiet' => ['https://schema.org/VegetarianDiet', 'https://schema.org/HalalDiet'],
                        ],
                        [
                            '@type' => 'MenuItem',
                            'name' => 'Tea',
                            'offers' => ['@type' => 'Offer', 'price' => '3.00', 'priceCurrency' => 'CAD', 'availability' => 'https://schema.org/SoldOut'],
                        ],
                    ],
                ],
            ],
        ], MenuJsonLd::toArray($this->menu(), 'https://menu.example.com/m/0123456789abcdef'));
    }

    public function testTheUrlIsOptional(): void
    {
        self::assertArrayNotHasKey('url', MenuJsonLd::toArray($this->menu()));
    }

    public function testEveryVariantOfASoldOutItemIsSoldOut(): void
    {
        $json = MenuJsonLd::encode($this->menu()->withAvailability('tee', Availability::SoldOut));

        self::assertStringContainsString('{"@type":"Offer","name":"Small","price":"25.00","priceCurrency":"CAD","availability":"https://schema.org/SoldOut"}', $json);
        self::assertStringContainsString('{"@type":"Offer","name":"XL","price":"28.00","priceCurrency":"CAD","availability":"https://schema.org/SoldOut"}', $json);
    }

    public function testHiddenItemsAreLeftOut(): void
    {
        $json = MenuJsonLd::encode($this->menu()->withAvailability('latte', Availability::Hidden)->withAvailability('tee', Availability::Hidden, 's'));

        self::assertStringNotContainsString('Latte', $json);
        self::assertStringNotContainsString('Small', $json);
        self::assertStringContainsString('"name":"Tea"', $json);
    }

    public function testTheJsonCannotCloseItsScriptElement(): void
    {
        $menu = new Menu('m', '</script><b>Café & co</b>', 'fr', []);

        self::assertSame(
            '{"@context":"https://schema.org","@type":"Menu","name":"\u003C/script\u003E\u003Cb\u003ECafé \u0026 co\u003C/b\u003E","inLanguage":"fr","url":"https://example.com/m","hasMenuSection":[]}',
            MenuJsonLd::encode($menu, 'https://example.com/m'),
        );
    }

    private function menu(): Menu
    {
        return new Menu('kiosk', 'Kiosk', 'en-CA', [
            new MenuSection('shop', 'Shop', [
                new MenuItem('tee', 'Tee', self::cad(2500), variants: [
                    new Variant('s', 'Small', self::cad(2500)),
                    new Variant('xl', 'XL', self::cad(2800), Availability::SoldOut),
                ]),
            ], 'Merch'),
            new MenuSection('drinks', 'Drinks', [
                new MenuItem('latte', 'Latte', self::cad(450), 'Oat or cow', diets: [Diet::Halal, Diet::Vegetarian]),
                new MenuItem('tea', 'Tea', self::cad(300), availability: Availability::SoldOut),
            ]),
        ]);
    }
}
