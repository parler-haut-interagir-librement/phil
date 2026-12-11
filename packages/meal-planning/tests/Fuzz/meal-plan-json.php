<?php

declare(strict_types=1);

/*
 * Any bytes read as a stored plan: refused with InvalidMealPlan, or read into a plan whose writing reads back to the
 * same writing, and whose kitchen sheet serves each guest of a meal once per course.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\MealPlanning\Exception\InvalidMealPlan;
use Phil\MealPlanning\Format\MealPlanJson;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $plan = MealPlanJson::decode($input);
    } catch (InvalidMealPlan) {
        return;
    }

    $written = MealPlanJson::encode($plan);

    if (MealPlanJson::encode(MealPlanJson::decode($written)) !== $written) {
        throw new LogicException('A plan does not read back as it was written.');
    }

    foreach ($plan->kitchenSheet() as $meal) {
        foreach ($meal->courses as $course) {
            $served = 0;

            foreach ($course->portions as $portion) {
                $served += $portion->count;
            }

            foreach ($course->substitutes as $substitute) {
                $served += $substitute->count;
            }

            if ($served !== $meal->guests) {
                throw new LogicException('A course does not serve each guest of its meal once.');
            }
        }
    }
});
