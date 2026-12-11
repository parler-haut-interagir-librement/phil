<?php

declare(strict_types=1);

namespace Phil\MealPlanning;

/**
 * A diet a guest follows and a dish suits. A dish declared for a stricter diet suits the looser ones it implies: a
 * vegan dish is also vegetarian, pescatarian and without pork. Halal and kosher imply nothing and are implied by
 * nothing: only the kitchen that prepares the dish can declare them.
 */
enum Diet: string
{
    case Vegetarian = 'vegetarian';
    case Vegan = 'vegan';
    case Pescatarian = 'pescatarian';
    case NoPork = 'no-pork';
    case Halal = 'halal';
    case Kosher = 'kosher';

    /**
     * Each diet once, in the order of the cases.
     *
     * @param list<self> $diets
     *
     * @return list<self>
     */
    public static function sorted(array $diets): array
    {
        return array_values(array_filter(self::cases(), static fn (self $case): bool => \in_array($case, $diets, true)));
    }

    /**
     * Whether a dish declared for these diets suits this one.
     *
     * @param list<self> $declared
     */
    public function isSuitedBy(array $declared): bool
    {
        return array_any($declared, fn (Diet $diet): bool => $diet === $this || \in_array($this, $diet->implies(), true));
    }

    /**
     * The looser diets a dish of this diet also suits.
     *
     * @return list<self>
     */
    public function implies(): array
    {
        return match ($this) {
            self::Vegan => [self::Vegetarian, self::Pescatarian, self::NoPork],
            self::Vegetarian => [self::Pescatarian, self::NoPork],
            self::Pescatarian => [self::NoPork],
            self::NoPork, self::Halal, self::Kosher => [],
        };
    }
}
