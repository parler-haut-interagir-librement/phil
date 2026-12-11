<?php

declare(strict_types=1);

namespace Phil\MealPlanning;

use Phil\MealPlanning\Exception\InvalidMealPlan;

/**
 * What the organiser asks guests, and nothing more: the allergens and diets the kitchen can act on, and whether it
 * asks about traces. An intake that carries anything else is refused rather than kept (Loi 25, art. 5: only what is
 * necessary). By default nothing is asked: each allergen and diet is listed on purpose.
 */
final readonly class IntakePolicy
{
    /** @var list<Allergen> */
    public array $allergens;

    /** @var list<Diet> */
    public array $diets;

    /**
     * @param list<Allergen> $allergens the allergens the form asks
     * @param list<Diet>     $diets     the diets the form asks
     * @param bool           $traces    whether the form asks if traces are to be avoided too
     */
    public function __construct(array $allergens = [], array $diets = [], public bool $traces = false)
    {
        $this->allergens = Allergen::sorted($allergens);
        $this->diets = Diet::sorted($diets);
    }

    /**
     * @throws InvalidMealPlan when the intake carries an allergen, a diet or traces the form does not ask
     */
    public function check(Intake $intake): void
    {
        foreach ($intake->needs->allergens as $allergen) {
            if (!\in_array($allergen, $this->allergens, true)) {
                throw InvalidMealPlan::because(\sprintf('the plan does not ask for the allergen "%s"', $allergen->value));
            }
        }

        foreach ($intake->needs->diets as $diet) {
            if (!\in_array($diet, $this->diets, true)) {
                throw InvalidMealPlan::because(\sprintf('the plan does not ask for the diet "%s"', $diet->value));
            }
        }

        if ($intake->needs->avoidTraces && !$this->traces) {
            throw InvalidMealPlan::because('the plan does not ask about traces');
        }
    }
}
