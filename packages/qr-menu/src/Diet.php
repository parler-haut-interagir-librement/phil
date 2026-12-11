<?php

declare(strict_types=1);

namespace Phil\QrMenu;

/**
 * A diet an item suits, each one a member of schema.org's `RestrictedDiet`, which the menu's JSON-LD writes in
 * `suitableForDiet`.
 */
enum Diet: string
{
    case Vegetarian = 'vegetarian';
    case Vegan = 'vegan';
    case GlutenFree = 'gluten-free';
    case LowLactose = 'low-lactose';
    case Halal = 'halal';
    case Kosher = 'kosher';

    public function schemaOrg(): string
    {
        return 'https://schema.org/'.match ($this) {
            self::Vegetarian => 'VegetarianDiet',
            self::Vegan => 'VeganDiet',
            self::GlutenFree => 'GlutenFreeDiet',
            self::LowLactose => 'LowLactoseDiet',
            self::Halal => 'HalalDiet',
            self::Kosher => 'KosherDiet',
        };
    }
}
