<?php

declare(strict_types=1);

namespace Phil\MealPlanning;

/**
 * What a guest cannot or will not eat, from closed lists and without free text: the allergens to keep off their
 * plate, whether even their traces, and the diets they follow. Never why: no diagnosis, no severity, no religion
 * named beyond the diet itself.
 */
final readonly class Needs
{
    /**
     * @param list<Allergen> $allergens
     * @param list<Diet>     $diets
     */
    private function __construct(
        public array $allergens,
        public array $diets,
        public bool $avoidTraces,
    ) {
    }

    /**
     * @param list<Allergen> $allergens   each kept once, in the order of the annex
     * @param list<Diet>     $diets       each kept once
     * @param bool           $avoidTraces whether the allergens' traces are kept off too; with no allergen, it is not
     */
    public static function of(array $allergens = [], array $diets = [], bool $avoidTraces = false): self
    {
        $allergens = Allergen::sorted($allergens);

        return new self($allergens, Diet::sorted($diets), $avoidTraces && [] !== $allergens);
    }

    public static function none(): self
    {
        return new self([], [], false);
    }

    public function isEmpty(): bool
    {
        return [] === $this->allergens && [] === $this->diets;
    }

    /**
     * The same for the same needs, whatever order they were given in: what groups the guests whose plates the kitchen
     * prepares alike.
     */
    public function key(): string
    {
        return implode(',', array_map(static fn (Allergen $allergen): string => $allergen->value, $this->allergens))
            .($this->avoidTraces ? '+traces' : '')
            .'|'.implode(',', array_map(static fn (Diet $diet): string => $diet->value, $this->diets));
    }
}
