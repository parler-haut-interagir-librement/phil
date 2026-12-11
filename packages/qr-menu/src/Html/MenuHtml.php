<?php

declare(strict_types=1);

namespace Phil\QrMenu\Html;

use NumberFormatter;
use Phil\Money\Money;
use Phil\QrMenu\Availability;
use Phil\QrMenu\Exception\InvalidMenu;
use Phil\QrMenu\Menu;
use Phil\QrMenu\MenuItem;
use Phil\QrMenu\MenuSection;
use Phil\QrMenu\Variant;
use Phil\QrMenu\Wording;
use ValueError;

/**
 * The menu as the page a guest opens from the code: plain HTML that reads in order, by keyboard and screen reader,
 * with no script and no picture needed. The hidden items are left out; a sold-out item stays, named so in words, and
 * carries the class `isSoldOut` for the style sheet to grey it. Each item states its allergens and diets in words.
 */
final class MenuHtml
{
    /**
     * @param Wording|null $wording      the words around the menu's texts; those of the menu's locale when null
     * @param int          $headingLevel the level of the menu's title, 1 to 4; sections and items take the next two
     *
     * @throws InvalidMenu when the heading level is out of 1 to 4
     */
    public static function render(Menu $menu, ?Wording $wording = null, int $headingLevel = 1): string
    {
        if ($headingLevel < 1 || $headingLevel > 4) {
            throw InvalidMenu::because(\sprintf('the heading level %d is out of 1 to 4', $headingLevel));
        }

        $wording ??= Wording::for($menu->locale);
        $prices = self::formatter($menu->locale);
        $listed = $menu->listed();
        $html = '<article class="qr-menu" lang="'.$menu->locale.'" data-menu-id="'.$menu->id.'">'
            .self::heading($headingLevel, $menu->title);

        foreach ($listed->sections as $section) {
            $html .= self::section($menu->id, $section, $wording, $prices, $headingLevel + 1);
        }

        return $html.'</article>';
    }

    private static function section(string $menuId, MenuSection $section, Wording $wording, NumberFormatter $prices, int $level): string
    {
        $id = $menuId.'-section-'.$section->id;

        return '<section class="qr-menu-section" aria-labelledby="'.$id.'">'
            .self::heading($level, $section->title, $id)
            .self::paragraph('qr-menu-description', $section->description)
            .'<ul class="qr-menu-items">'
            .implode('', array_map(static fn (MenuItem $item): string => self::item($item, $wording, $prices, $level + 1), $section->items))
            .'</ul></section>';
    }

    private static function item(MenuItem $item, Wording $wording, NumberFormatter $prices, int $level): string
    {
        $soldOut = $item->isSoldOut();
        $html = '<li class="qr-menu-item'.($soldOut ? ' isSoldOut' : '').'" data-item-id="'.$item->id.'">'
            .self::heading($level, $item->name)
            .self::paragraph('qr-menu-price', self::price($item->price, $prices))
            .self::paragraph('qr-menu-description', $item->description);

        if ([] !== $item->allergens) {
            $html .= self::paragraph('qr-menu-allergens', $wording->contains.' '.implode(', ', array_map($wording->allergen(...), $item->allergens)));
        }

        if ([] !== $item->diets) {
            $html .= self::paragraph('qr-menu-diets', $wording->suitableFor.' '.implode(', ', array_map($wording->diet(...), $item->diets)));
        }

        if ($soldOut) {
            $html .= self::paragraph('qr-menu-sold-out', $wording->soldOut);
        }

        if ([] !== $item->variants) {
            $html .= '<ul class="qr-menu-variants">'
                .implode('', array_map(static fn (Variant $variant): string => self::variant($variant, $wording, $prices), $item->variants))
                .'</ul>';
        }

        return $html.'</li>';
    }

    private static function variant(Variant $variant, Wording $wording, NumberFormatter $prices): string
    {
        $soldOut = Availability::SoldOut === $variant->availability;

        return '<li class="qr-menu-variant'.($soldOut ? ' isSoldOut' : '').'" data-variant-id="'.$variant->id.'">'
            .'<span class="qr-menu-variant-label">'.self::escape($variant->label).'</span> '
            .'<span class="qr-menu-price">'.self::escape(self::price($variant->price, $prices)).'</span>'
            .($soldOut ? ' <span class="qr-menu-sold-out">'.self::escape($wording->soldOut).'</span>' : '')
            .'</li>';
    }

    /**
     * The prices in the menu's locale, or in English for a tag intl does not know, which it refuses rather than
     * falling back.
     */
    private static function formatter(string $locale): NumberFormatter
    {
        try {
            return new NumberFormatter($locale, NumberFormatter::CURRENCY);
        } catch (ValueError) {
            return new NumberFormatter('en', NumberFormatter::CURRENCY);
        }
    }

    private static function price(Money $price, NumberFormatter $prices): string
    {
        return (string) $prices->formatCurrency((float) $price->toDecimal(), $price->currency->code);
    }

    private static function heading(int $level, string $text, ?string $id = null): string
    {
        return '<h'.$level.(null === $id ? '' : ' id="'.$id.'"').'>'.self::escape($text).'</h'.$level.'>';
    }

    private static function paragraph(string $class, string $text): string
    {
        return '' === $text ? '' : '<p class="'.$class.'">'.self::escape($text).'</p>';
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8');
    }
}
