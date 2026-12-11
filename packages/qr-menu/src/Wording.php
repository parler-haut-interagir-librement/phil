<?php

declare(strict_types=1);

namespace Phil\QrMenu;

/**
 * The words the library writes around the menu's own texts, in the menu's language: English and French built in,
 * any other given by the application, from its translations.
 */
final readonly class Wording
{
    /**
     * @param array<string, string> $allergens the name of each allergen, by its value; the value when missing
     * @param array<string, string> $diets     the name of each diet, by its value; the value when missing
     */
    public function __construct(
        public string $soldOut,
        public string $contains,
        public string $suitableFor,
        public string $scanToRead,
        public array $allergens,
        public array $diets,
    ) {
    }

    /**
     * French for a French locale, such as `fr` or `fr-CA`; English otherwise.
     */
    public static function for(string $locale): self
    {
        return 1 === preg_match('/^fr(?:[-_]|$)/', $locale) ? self::french() : self::english();
    }

    public static function english(): self
    {
        return new self(
            'Sold out',
            'Contains:',
            'Suitable for:',
            'Scan to read the menu, or open',
            [
                'gluten' => 'gluten',
                'crustaceans' => 'crustaceans',
                'eggs' => 'eggs',
                'fish' => 'fish',
                'peanuts' => 'peanuts',
                'soy' => 'soy',
                'milk' => 'milk',
                'tree-nuts' => 'tree nuts',
                'celery' => 'celery',
                'mustard' => 'mustard',
                'sesame' => 'sesame',
                'sulphites' => 'sulphites',
                'lupin' => 'lupin',
                'molluscs' => 'molluscs',
            ],
            [
                'vegetarian' => 'vegetarian',
                'vegan' => 'vegan',
                'gluten-free' => 'gluten-free',
                'low-lactose' => 'low-lactose',
                'halal' => 'halal',
                'kosher' => 'kosher',
            ],
        );
    }

    public static function french(): self
    {
        return new self(
            'Épuisé',
            'Contient :',
            'Convient au régime :',
            'Balayez pour lire le menu, ou ouvrez',
            [
                'gluten' => 'gluten',
                'crustaceans' => 'crustacés',
                'eggs' => 'œufs',
                'fish' => 'poisson',
                'peanuts' => 'arachides',
                'soy' => 'soja',
                'milk' => 'lait',
                'tree-nuts' => 'noix',
                'celery' => 'céleri',
                'mustard' => 'moutarde',
                'sesame' => 'sésame',
                'sulphites' => 'sulfites',
                'lupin' => 'lupin',
                'molluscs' => 'mollusques',
            ],
            [
                'vegetarian' => 'végétarien',
                'vegan' => 'végétalien',
                'gluten-free' => 'sans gluten',
                'low-lactose' => 'faible en lactose',
                'halal' => 'halal',
                'kosher' => 'casher',
            ],
        );
    }

    public function allergen(Allergen $allergen): string
    {
        return $this->allergens[$allergen->value] ?? $allergen->value;
    }

    public function diet(Diet $diet): string
    {
        return $this->diets[$diet->value] ?? $diet->value;
    }
}
