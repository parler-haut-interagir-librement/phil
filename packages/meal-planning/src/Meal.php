<?php

declare(strict_types=1);

namespace Phil\MealPlanning;

use DateTimeImmutable;
use Phil\MealPlanning\Exception\InvalidMealPlan;
use Phil\MealPlanning\Internal\Rules;

/**
 * A meal of the event, on a day, and its courses: its menu.
 */
final readonly class Meal
{
    public const int MAX_LABEL = 100;

    public const int MAX_COURSES = 10;

    /**
     * @param non-empty-string $id
     * @param non-empty-string $label
     * @param list<Course>     $courses
     */
    private function __construct(
        public string $id,
        public DateTimeImmutable $day,
        public string $label,
        public array $courses,
    ) {
    }

    /**
     * @param DateTimeImmutable $day     the day it is served, read where it was given; its time is dropped
     * @param list<Course>      $courses 1 to `MAX_COURSES`
     *
     * @throws InvalidMealPlan when a part breaks a rule
     */
    public static function of(string $id, DateTimeImmutable $day, string $label, array $courses): self
    {
        $id = Rules::id($id, 'a meal');
        $label = Rules::text($label, 'the label of a meal', self::MAX_LABEL);

        if ([] === $courses || \count($courses) > self::MAX_COURSES) {
            throw InvalidMealPlan::because(\sprintf('the meal "%s" has not 1 to %d courses', $id, self::MAX_COURSES));
        }

        return new self($id, Rules::day($day), $label, $courses);
    }

    /**
     * @return list<non-empty-string> each dish the menu names, once
     */
    public function dishes(): array
    {
        return array_values(array_unique(array_merge(...array_map(static fn (Course $course): array => $course->dishes, $this->courses))));
    }
}
