<?php

declare(strict_types=1);

namespace Phil\MealPlanning;

/**
 * The fourteen allergens of EU Regulation 1169/2011 (Annex II), which also cover the priority allergens of Health
 * Canada, wheat and triticale falling under gluten. The values are those of phil/qr-menu, so a dish and a menu item
 * speak of the same allergen; the cases are in the order of the annex, the order a label lists them in.
 */
enum Allergen: string
{
    case Gluten = 'gluten';
    case Crustaceans = 'crustaceans';
    case Eggs = 'eggs';
    case Fish = 'fish';
    case Peanuts = 'peanuts';
    case Soy = 'soy';
    case Milk = 'milk';
    case TreeNuts = 'tree-nuts';
    case Celery = 'celery';
    case Mustard = 'mustard';
    case Sesame = 'sesame';
    case Sulphites = 'sulphites';
    case Lupin = 'lupin';
    case Molluscs = 'molluscs';

    /**
     * Each allergen once, in the order of the annex.
     *
     * @param list<self> $allergens
     *
     * @return list<self>
     */
    public static function sorted(array $allergens): array
    {
        return array_values(array_filter(self::cases(), static fn (self $case): bool => \in_array($case, $allergens, true)));
    }
}
