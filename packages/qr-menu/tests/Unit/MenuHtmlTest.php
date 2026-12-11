<?php

declare(strict_types=1);

namespace Phil\QrMenu\Tests\Unit;

use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\QrMenu\Allergen;
use Phil\QrMenu\Availability;
use Phil\QrMenu\Diet;
use Phil\QrMenu\Exception\InvalidMenu;
use Phil\QrMenu\Html\MenuHtml;
use Phil\QrMenu\Menu;
use Phil\QrMenu\MenuItem;
use Phil\QrMenu\MenuSection;
use Phil\QrMenu\Variant;
use Phil\QrMenu\Wording;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MenuHtml::class)]
final class MenuHtmlTest extends TestCase
{
    use Prices;

    public function testTheMenuReadsInOrder(): void
    {
        self::assertSame(
            '<article class="qr-menu" lang="en-CA" data-menu-id="kiosk"><h1>The &lt;kiosk&gt;</h1>'
            .'<section class="qr-menu-section" aria-labelledby="kiosk-section-shop"><h2 id="kiosk-section-shop">Shop &amp; more</h2>'
            .'<p class="qr-menu-description">Sizes &quot;S&quot; to &apos;XL&apos;</p><ul class="qr-menu-items">'
            .'<li class="qr-menu-item" data-item-id="tee"><h3>Gnome tee</h3><p class="qr-menu-price">$25.00</p>'
            .'<ul class="qr-menu-variants">'
            .'<li class="qr-menu-variant" data-variant-id="s"><span class="qr-menu-variant-label">S &lt;small&gt;</span> <span class="qr-menu-price">$25.00</span></li>'
            .'<li class="qr-menu-variant isSoldOut" data-variant-id="xl"><span class="qr-menu-variant-label">XL</span> <span class="qr-menu-price">$28.00</span> <span class="qr-menu-sold-out">Sold out</span></li>'
            .'</ul></li></ul></section>'
            .'<section class="qr-menu-section" aria-labelledby="kiosk-section-drinks"><h2 id="kiosk-section-drinks">Drinks</h2><ul class="qr-menu-items">'
            .'<li class="qr-menu-item isSoldOut" data-item-id="latte"><h3>Latte</h3><p class="qr-menu-price">$4.50</p>'
            .'<p class="qr-menu-description">Oat or cow</p><p class="qr-menu-allergens">Contains: gluten, milk</p>'
            .'<p class="qr-menu-diets">Suitable for: vegetarian, halal</p><p class="qr-menu-sold-out">Sold out</p></li>'
            .'</ul></section></article>',
            MenuHtml::render($this->menu()),
        );
    }

    public function testTheWordsFollowTheLocale(): void
    {
        $html = MenuHtml::render(new Menu('m', 'Menu', 'fr-CA', [new MenuSection('s', 'S', [
            new MenuItem('a', 'A', self::cad(450), allergens: [Allergen::Eggs], diets: [Diet::Kosher], availability: Availability::SoldOut),
        ])]));

        self::assertStringContainsString('<p class="qr-menu-price">4,50'."\u{A0}".'$</p>', $html);
        self::assertStringContainsString('<p class="qr-menu-allergens">Contient : œufs</p><p class="qr-menu-diets">Convient au régime : casher</p><p class="qr-menu-sold-out">Épuisé</p>', $html);
    }

    public function testTheApplicationMayGiveItsOwnWords(): void
    {
        $wording = new Wording('Agotado', 'Contiene:', 'Apto para:', 'Escanee', ['milk' => 'leche'], []);
        $html = MenuHtml::render(new Menu('m', 'Menú', 'es', [new MenuSection('s', 'S', [
            new MenuItem('a', 'A', self::cad(450), allergens: [Allergen::Milk], availability: Availability::SoldOut),
        ])]), $wording);

        self::assertStringContainsString('<p class="qr-menu-allergens">Contiene: leche</p><p class="qr-menu-sold-out">Agotado</p>', $html);
    }

    public function testThePriceHasThePrecisionOfItsCurrency(): void
    {
        $html = MenuHtml::render(new Menu('m', 'Menu', 'en', [new MenuSection('s', 'S', [
            new MenuItem('a', 'A', Money::ofDecimal('1200', Currency::of('JPY'))),
        ])]));

        self::assertStringContainsString('<p class="qr-menu-price">¥1,200</p>', $html);
    }

    public function testALocaleIntlDoesNotKnowHasItsPricesInEnglish(): void
    {
        $html = MenuHtml::render(new Menu('m', 'Menu', 'fw', [new MenuSection('s', 'S', [new MenuItem('a', 'A', self::cad(450))])]));

        self::assertStringContainsString('<p class="qr-menu-price">CA$4.50</p>', $html);
        self::assertStringContainsString('lang="fw"', $html);
    }

    public function testHiddenItemsAndEmptySectionsAreLeftOut(): void
    {
        $menu = $this->menu()->withAvailability('latte', Availability::Hidden)->withAvailability('tee', Availability::Hidden, 's');
        $html = MenuHtml::render($menu);

        self::assertStringNotContainsString('latte', $html);
        self::assertStringNotContainsString('Drinks', $html);
        self::assertStringNotContainsString('data-variant-id="s"', $html);
        self::assertStringContainsString('data-variant-id="xl"', $html);
    }

    public function testTheHeadingsStartAtTheLevelGiven(): void
    {
        $html = MenuHtml::render($this->menu(), headingLevel: 4);

        self::assertStringContainsString('<h4>The &lt;kiosk&gt;</h4>', $html);
        self::assertStringContainsString('<h5 id="kiosk-section-shop">Shop &amp; more</h5>', $html);
        self::assertStringContainsString('<h6>Gnome tee</h6>', $html);
    }

    public function testAHeadingLevelBelowOneIsRefused(): void
    {
        $this->expectExceptionObject(InvalidMenu::because('the heading level 0 is out of 1 to 4'));

        MenuHtml::render($this->menu(), headingLevel: 0);
    }

    public function testAHeadingLevelAboveFourIsRefused(): void
    {
        $this->expectExceptionObject(InvalidMenu::because('the heading level 5 is out of 1 to 4'));

        MenuHtml::render($this->menu(), headingLevel: 5);
    }

    private function menu(): Menu
    {
        return new Menu('kiosk', 'The <kiosk>', 'en-CA', [
            new MenuSection('shop', 'Shop & more', [
                new MenuItem('tee', 'Gnome tee', self::cad(2500), variants: [
                    new Variant('s', 'S <small>', self::cad(2500)),
                    new Variant('xl', 'XL', self::cad(2800), Availability::SoldOut),
                ]),
            ], 'Sizes "S" to \'XL\''),
            new MenuSection('drinks', 'Drinks', [
                new MenuItem('latte', 'Latte', self::cad(450), 'Oat or cow', [Allergen::Milk, Allergen::Gluten], [Diet::Halal, Diet::Vegetarian], Availability::SoldOut),
            ]),
        ]);
    }
}
