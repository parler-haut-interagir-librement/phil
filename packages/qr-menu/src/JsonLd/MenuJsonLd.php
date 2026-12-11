<?php

declare(strict_types=1);

namespace Phil\QrMenu\JsonLd;

use Phil\Money\Money;
use Phil\Money\SchemaOrg;
use Phil\QrMenu\Availability;
use Phil\QrMenu\Diet;
use Phil\QrMenu\Menu;
use Phil\QrMenu\MenuItem;
use Phil\QrMenu\MenuSection;
use Phil\QrMenu\Variant;

/**
 * The menu as schema.org reads it, for the page's `<script type="application/ld+json">`: a `Menu` of `MenuSection`s
 * and `MenuItem`s, each offered at its price, `InStock` or `SoldOut`, and the diets it suits. Hidden items are left
 * out. schema.org has no property for allergens: the page's HTML states them.
 */
final class MenuJsonLd
{
    private const string IN_STOCK = 'https://schema.org/InStock';

    private const string SOLD_OUT = 'https://schema.org/SoldOut';

    /**
     * @param string|null $url the address of the menu's page
     *
     * @return array<string, mixed>
     */
    public static function toArray(Menu $menu, ?string $url = null): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'Menu',
            'name' => $menu->title,
            'inLanguage' => $menu->locale,
            ...(null === $url ? [] : ['url' => $url]),
            'hasMenuSection' => array_map(self::section(...), $menu->listed()->sections),
        ];
    }

    /**
     * The JSON to put in the script element as is: `<`, `>` and `&` are escaped, so no text of the menu closes it.
     */
    public static function encode(Menu $menu, ?string $url = null): string
    {
        return json_encode(self::toArray($menu, $url), \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private static function section(MenuSection $section): array
    {
        return [
            '@type' => 'MenuSection',
            'name' => $section->title,
            ...self::description($section->description),
            'hasMenuItem' => array_map(self::item(...), $section->items),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function item(MenuItem $item): array
    {
        $soldOut = Availability::SoldOut === $item->availability;
        $offers = [] === $item->variants
            ? self::offer(null, $item->price, $soldOut)
            : array_map(static fn (Variant $variant): array => self::offer($variant->label, $variant->price, $soldOut || Availability::SoldOut === $variant->availability), $item->variants);

        return [
            '@type' => 'MenuItem',
            'name' => $item->name,
            ...self::description($item->description),
            'offers' => $offers,
            ...([] === $item->diets ? [] : ['suitableForDiet' => array_map(static fn (Diet $diet): string => $diet->schemaOrg(), $item->diets)]),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function offer(?string $name, Money $price, bool $soldOut): array
    {
        return [
            '@type' => 'Offer',
            ...(null === $name ? [] : ['name' => $name]),
            ...SchemaOrg::price($price),
            'availability' => $soldOut ? self::SOLD_OUT : self::IN_STOCK,
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function description(string $description): array
    {
        return '' === $description ? [] : ['description' => $description];
    }
}
