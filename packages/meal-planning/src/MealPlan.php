<?php

declare(strict_types=1);

namespace Phil\MealPlanning;

use DateTimeImmutable;
use Phil\MealPlanning\Exception\InvalidMealPlan;
use Phil\MealPlanning\Exception\UnknownEntry;
use Phil\MealPlanning\Internal\Rules;
use Phil\MealPlanning\View\KitchenCourse;
use Phil\MealPlanning\View\KitchenMeal;
use Phil\MealPlanning\View\Portion;
use Phil\MealPlanning\View\ServiceLabel;
use Phil\MealPlanning\View\Substitute;

/**
 * The meals of an event, always valid: its dishes, its menus, what the organiser asks guests and what each guest
 * declared. Every change returns a new plan.
 *
 * The kitchen reads counts, never a guest; the service reads one label per guest with needs; once the event is over
 * by the set number of days, `purged()` drops every intake and keeps the menus.
 */
final readonly class MealPlan
{
    public const int MAX_DISHES = 500;

    public const int MAX_MEALS = 100;

    public const int MAX_GUESTS = 10_000;

    public const int DEFAULT_PURGE_AFTER_DAYS = 30;

    /**
     * @param non-empty-string $event
     * @param list<Dish>       $dishes
     * @param list<Meal>       $meals
     * @param list<Intake>     $intakes
     */
    private function __construct(
        public string $event,
        public DateTimeImmutable $endsOn,
        public IntakePolicy $policy,
        public array $dishes,
        public array $meals,
        public array $intakes,
    ) {
    }

    /**
     * @param DateTimeImmutable $endsOn  the last day of the event, read where it was given; its time is dropped
     * @param list<Dish>        $dishes  their ids unique, at most `MAX_DISHES`
     * @param list<Meal>        $meals   their ids unique, served by the last day, naming only the plan's dishes, at most
     *                                   `MAX_MEALS`
     * @param list<Intake>      $intakes one per guest, carrying only what the policy asks, naming only the plan's
     *                                   meals, at most `MAX_GUESTS`
     *
     * @throws InvalidMealPlan when a part breaks a rule; the message names its place, such as `intakes[3]`
     */
    public static function of(string $event, DateTimeImmutable $endsOn, IntakePolicy $policy = new IntakePolicy(), array $dishes = [], array $meals = [], array $intakes = []): self
    {
        $event = Rules::id($event, 'an event');
        $endsOn = Rules::day($endsOn);
        self::unique(array_map(static fn (Dish $dish): string => $dish->id, $dishes), 'dishes', self::MAX_DISHES);
        $known = array_flip(array_map(static fn (Dish $dish): string => $dish->id, $dishes));

        foreach ($meals as $index => $meal) {
            foreach ($meal->dishes() as $dish) {
                if (!isset($known[$dish])) {
                    throw InvalidMealPlan::at('meals['.$index.']', \sprintf('"%s" is not a dish of the plan', $dish));
                }
            }

            if ($meal->day > $endsOn) {
                throw InvalidMealPlan::at('meals['.$index.']', 'it is served after the last day of the event');
            }
        }

        self::unique(array_map(static fn (Meal $meal): string => $meal->id, $meals), 'meals', self::MAX_MEALS);
        $served = array_flip(array_map(static fn (Meal $meal): string => $meal->id, $meals));

        foreach ($intakes as $index => $intake) {
            try {
                $policy->check($intake);
            } catch (InvalidMealPlan $invalidMealPlan) {
                throw InvalidMealPlan::at('intakes['.$index.']', $invalidMealPlan->reason);
            }

            foreach ($intake->meals ?? [] as $meal) {
                if (!isset($served[$meal])) {
                    throw InvalidMealPlan::at('intakes['.$index.']', \sprintf('"%s" is not a meal of the plan', $meal));
                }
            }
        }

        self::unique(array_map(static fn (Intake $intake): string => $intake->guest, $intakes), 'intakes', self::MAX_GUESTS);

        return new self($event, $endsOn, $policy, $dishes, $meals, $intakes);
    }

    /**
     * @throws InvalidMealPlan when an intake carries what the new policy does not ask: the guest declares again first
     */
    public function withPolicy(IntakePolicy $policy): self
    {
        return self::of($this->event, $this->endsOn, $policy, $this->dishes, $this->meals, $this->intakes);
    }

    /**
     * Moves the last day of the event, and so the day its intakes are due for purging.
     *
     * @throws InvalidMealPlan when a meal would be served after it
     */
    public function rescheduled(DateTimeImmutable $endsOn): self
    {
        return self::of($this->event, $endsOn, $this->policy, $this->dishes, $this->meals, $this->intakes);
    }

    /**
     * Adds a dish, or replaces the dish of the same id: the menus that name it serve the new recipe.
     *
     * @throws InvalidMealPlan when the plan is full
     */
    public function withDish(Dish $dish): self
    {
        return self::of($this->event, $this->endsOn, $this->policy, $this->replaced($this->dishes, $dish, static fn (Dish $candidate): bool => $candidate->id === $dish->id), $this->meals, $this->intakes);
    }

    /**
     * @throws UnknownEntry    when the plan has no such dish
     * @throws InvalidMealPlan when a menu still names it
     */
    public function withoutDish(string $id): self
    {
        $this->dish($id);

        return self::of($this->event, $this->endsOn, $this->policy, array_values(array_filter($this->dishes, static fn (Dish $dish): bool => $dish->id !== $id)), $this->meals, $this->intakes);
    }

    /**
     * Adds a meal, or replaces the meal of the same id.
     *
     * @throws InvalidMealPlan when the meal names a dish the plan lacks, is served after the event, or the plan is full
     */
    public function withMeal(Meal $meal): self
    {
        return self::of($this->event, $this->endsOn, $this->policy, $this->dishes, $this->replaced($this->meals, $meal, static fn (Meal $candidate): bool => $candidate->id === $meal->id), $this->intakes);
    }

    /**
     * @throws UnknownEntry    when the plan has no such meal
     * @throws InvalidMealPlan when a guest still takes it by name
     */
    public function withoutMeal(string $id): self
    {
        $this->meal($id);

        return self::of($this->event, $this->endsOn, $this->policy, $this->dishes, array_values(array_filter($this->meals, static fn (Meal $meal): bool => $meal->id !== $id)), $this->intakes);
    }

    /**
     * Takes in a guest's intake, or replaces the one they gave.
     *
     * @throws InvalidMealPlan when it carries what the policy does not ask, names a meal the plan lacks, or the plan is
     *                         full
     */
    public function withIntake(Intake $intake): self
    {
        return self::of($this->event, $this->endsOn, $this->policy, $this->dishes, $this->meals, $this->replaced($this->intakes, $intake, static fn (Intake $candidate): bool => $candidate->guest === $intake->guest));
    }

    /**
     * Removes a guest's intake, when they cancel or ask for their data to be erased; a guest without one leaves the
     * plan as it is, so that an erasure runs again safely.
     */
    public function withoutIntake(string $guest): self
    {
        return new self($this->event, $this->endsOn, $this->policy, $this->dishes, $this->meals, array_values(array_filter($this->intakes, static fn (Intake $intake): bool => $intake->guest !== $guest)));
    }

    /**
     * @throws UnknownEntry
     */
    public function dish(string $id): Dish
    {
        return array_find($this->dishes, static fn (Dish $dish): bool => $dish->id === $id) ?? throw UnknownEntry::dish($id);
    }

    /**
     * @throws UnknownEntry
     */
    public function meal(string $id): Meal
    {
        return array_find($this->meals, static fn (Meal $meal): bool => $meal->id === $id) ?? throw UnknownEntry::meal($id);
    }

    /**
     * A guest's intake, for them to read again or to export on request; `null` when they gave none.
     */
    public function intake(string $guest): ?Intake
    {
        return array_find($this->intakes, static fn (Intake $intake): bool => $intake->guest === $guest);
    }

    /**
     * How many guests take a meal.
     *
     * @throws UnknownEntry
     */
    public function headcount(string $meal): int
    {
        return \count($this->guestsAt($this->meal($meal)));
    }

    /**
     * The reduced view of the kitchen: for each meal, in the plan's order, the portions of each dish and the plates to
     * make apart, counted by needs and never by guest.
     *
     * @return list<KitchenMeal>
     */
    public function kitchenSheet(): array
    {
        return array_map(function (Meal $meal): KitchenMeal {
            $guests = $this->guestsAt($meal);
            $courses = [];

            foreach ($meal->courses as $course) {
                $counts = array_fill_keys($course->dishes, 0);
                $substitutes = [];

                foreach ($guests as $intake) {
                    $plate = $this->plate($course, $intake->needs);

                    if (null !== $plate) {
                        ++$counts[$plate];

                        continue;
                    }

                    $key = $intake->needs->key();
                    $substitutes[$key] = new Substitute($intake->needs, ($substitutes[$key]->count ?? 0) + 1);
                }

                ksort($substitutes, \SORT_STRING);
                $courses[] = new KitchenCourse(
                    $course->label,
                    array_map(function (string $id) use ($counts): Portion {
                        $dish = $this->dish($id);

                        return new Portion($dish->id, $dish->name, $counts[$id], $dish->ingredientsFor($counts[$id]));
                    }, $course->dishes),
                    array_values($substitutes),
                );
            }

            return new KitchenMeal($meal->id, $meal->day, $meal->label, \count($guests), $courses);
        }, $this->meals);
    }

    /**
     * The labels of the plates at a meal, for the service: one per guest with needs, in the order of their ids.
     *
     * @return list<ServiceLabel>
     *
     * @throws UnknownEntry
     */
    public function serviceLabels(string $meal): array
    {
        $served = $this->meal($meal);
        $labels = [];

        foreach ($this->guestsAt($served) as $intake) {
            if ($intake->needs->isEmpty()) {
                continue;
            }

            $labels[] = new ServiceLabel(
                $intake->guest,
                $served->id,
                $intake->needs->allergens,
                $intake->needs->diets,
                $intake->needs->avoidTraces,
                array_map(fn (Course $course): ?string => $this->plate($course, $intake->needs), $served->courses),
            );
        }

        return $labels;
    }

    /**
     * What to buy for every meal: the ingredients of each dish scaled to its portions at each meal, each rounded up,
     * then added up by name and unit, sorted by name. The plates made apart are the kitchen's to add.
     *
     * @return list<Quantity>
     */
    public function shoppingList(): array
    {
        $lines = [];

        foreach ($this->kitchenSheet() as $meal) {
            foreach ($meal->courses as $course) {
                foreach ($course->portions as $portion) {
                    foreach ($portion->ingredients as $quantity) {
                        $name = mb_strtolower($quantity->ingredient);
                        $unit = $quantity->unit->value;
                        $lines[$name][$unit] = new Quantity($lines[$name][$unit]->ingredient ?? $quantity->ingredient, ($lines[$name][$unit]->amount ?? 0) + $quantity->amount, $quantity->unit);
                    }
                }
            }
        }

        ksort($lines, \SORT_STRING);

        return array_merge(...array_map(static function (array $units): array {
            ksort($units, \SORT_STRING);

            return array_values($units);
        }, array_values($lines)));
    }

    /**
     * Whether the intakes are due for purging on a day: the set number of days after the last day of the event.
     *
     * @param DateTimeImmutable $today read as a day where it was given
     *
     * @throws InvalidMealPlan when the number of days is negative
     */
    public function isDueForPurge(DateTimeImmutable $today, int $afterDays = self::DEFAULT_PURGE_AFTER_DAYS): bool
    {
        if ($afterDays < 0) {
            throw InvalidMealPlan::because('the purge comes 0 or more days after the event ends');
        }

        return Rules::day($today) >= $this->endsOn->modify(\sprintf('+%d days', $afterDays));
    }

    /**
     * The plan without a single intake: the menus, dishes and policy stay, for the next event.
     */
    public function purged(): self
    {
        return new self($this->event, $this->endsOn, $this->policy, $this->dishes, $this->meals, []);
    }

    /**
     * @return list<Intake> in the order of the guests' ids
     */
    private function guestsAt(Meal $meal): array
    {
        $guests = array_filter($this->intakes, static fn (Intake $intake): bool => $intake->takes($meal->id));
        usort($guests, static fn (Intake $a, Intake $b): int => strcmp($a->guest, $b->guest));

        return $guests;
    }

    /**
     * The first dish of the course safe for the needs, or `null` when the plate is made apart.
     *
     * @return non-empty-string|null
     */
    private function plate(Course $course, Needs $needs): ?string
    {
        return array_find($course->dishes, fn (string $id): bool => $this->dish($id)->isSafeFor($needs));
    }

    /**
     * @template T of object
     *
     * @param list<T>           $items
     * @param T                 $item
     * @param callable(T): bool $same
     *
     * @return list<T>
     */
    private function replaced(array $items, object $item, callable $same): array
    {
        $index = array_find_key($items, $same);

        if (null === $index) {
            return [...$items, $item];
        }

        $items[$index] = $item;

        return $items;
    }

    /**
     * @param list<string> $ids
     *
     * @throws InvalidMealPlan
     */
    private static function unique(array $ids, string $what, int $maximum): void
    {
        if (\count($ids) > $maximum) {
            throw InvalidMealPlan::at($what, \sprintf('more than %d', $maximum));
        }

        foreach (array_count_values($ids) as $id => $count) {
            if ($count > 1) {
                throw InvalidMealPlan::at($what, \sprintf('"%s" is there twice', $id));
            }
        }
    }
}
