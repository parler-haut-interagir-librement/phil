<?php

declare(strict_types=1);

namespace Phil\MealPlanning\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\MealPlanning\Course;
use Phil\MealPlanning\Exception\InvalidMealPlan;
use Phil\MealPlanning\Meal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Course::class)]
#[CoversClass(Meal::class)]
final class MealTest extends TestCase
{
    public function testACourseServesItsUsualDishThenItsAlternatives(): void
    {
        $course = Course::of(' Main ', ['stew', 'dal']);

        self::assertSame('Main', $course->label);
        self::assertSame(['stew', 'dal'], $course->dishes);
    }

    public function testACourseHasADish(): void
    {
        $this->expectExceptionObject(InvalidMealPlan::because('the course "Main" has no dish'));

        Course::of('Main', []);
    }

    public function testACourseHasAtMostItsMaximumOfDishes(): void
    {
        $dishes = array_map(static fn (int $index): string => 'd'.$index, range(1, Course::MAX_DISHES));

        self::assertCount(Course::MAX_DISHES, Course::of('Main', $dishes)->dishes);

        $this->expectExceptionObject(InvalidMealPlan::because('more than 10 dishes of a course'));

        Course::of('Main', [...$dishes, 'extra']);
    }

    public function testTheLabelOfACourseIsShort(): void
    {
        $this->expectExceptionObject(InvalidMealPlan::because('the label of a course is longer than 50 characters'));

        Course::of(str_repeat('a', Course::MAX_LABEL + 1), ['stew']);
    }

    public function testAMealIsServedOnTheDayItWasGivenOn(): void
    {
        $meal = Meal::of('sat-dinner', new DateTimeImmutable('2027-06-12T23:30:00', new DateTimeZone('America/Montreal')), ' Saturday  dinner ', [Course::of('Main', ['stew', 'dal']), Course::of('Dessert', ['stew', 'cake'])]);

        self::assertSame('sat-dinner', $meal->id);
        self::assertSame('2027-06-12T00:00:00+00:00', $meal->day->format(\DATE_ATOM));
        self::assertSame('Saturday dinner', $meal->label);
        self::assertCount(2, $meal->courses);
        self::assertSame(['stew', 'dal', 'cake'], $meal->dishes());
    }

    public function testAMealHasACourse(): void
    {
        $this->expectExceptionObject(InvalidMealPlan::because('the meal "sat" has not 1 to 10 courses'));

        Meal::of('sat', new DateTimeImmutable('2027-06-12'), 'Saturday', []);
    }

    public function testAMealHasAtMostItsMaximumOfCourses(): void
    {
        $courses = array_fill(0, Meal::MAX_COURSES, Course::of('Tasting', ['a']));

        self::assertCount(Meal::MAX_COURSES, Meal::of('sat', new DateTimeImmutable('2027-06-12'), 'Saturday', $courses)->courses);

        $this->expectExceptionObject(InvalidMealPlan::because('the meal "sat" has not 1 to 10 courses'));

        Meal::of('sat', new DateTimeImmutable('2027-06-12'), 'Saturday', [...$courses, Course::of('More', ['a'])]);
    }

    public function testTheLabelOfAMealFollowsTheRuleOfTexts(): void
    {
        $this->expectExceptionObject(InvalidMealPlan::because('the label of a meal is longer than 100 characters'));

        Meal::of('sat', new DateTimeImmutable('2027-06-12'), str_repeat('a', Meal::MAX_LABEL + 1), [Course::of('Main', ['a'])]);
    }
}
