<?php

declare(strict_types=1);

namespace Phil\Competencies\Plan;

use Phil\Competencies\Exception\InvalidPlan;
use Phil\Competencies\Framework;
use Phil\Competencies\Proficiencies;

/**
 * Reads a plan against its framework and a person's proficiencies: a target asking for proficiency is met by a
 * proficient competency, a target asking for a level by that level or a higher one. A template or a plan is checked
 * against its framework before it is kept: every target names a competency of the framework and a level of its scale.
 *
 * The evaluator keeps nothing between two calls.
 */
final readonly class PlanEvaluator
{
    /**
     * @throws InvalidPlan when the plan reads another framework, or a target names a competency or a level the
     *                     framework does not hold
     */
    public function check(LearningPlanTemplate|LearningPlan $plan, Framework $framework): void
    {
        if ($plan->frameworkId !== $framework->id) {
            throw InvalidPlan::because(\sprintf('the plan reads the framework "%s", not "%s"', $plan->frameworkId, $framework->id));
        }

        foreach ($plan->targets as $target) {
            if (!$framework->has($target->competencyId)) {
                throw InvalidPlan::because(\sprintf('the framework "%s" holds no competency "%s"', $framework->id, $target->competencyId));
            }

            if (null !== $target->requiredLevel && !$framework->scale->has($target->requiredLevel)) {
                throw InvalidPlan::because(\sprintf('the scale of the framework "%s" holds no level "%s"', $framework->id, $target->requiredLevel));
            }
        }
    }

    /**
     * @throws InvalidPlan when the plan or the proficiencies do not read this framework, or a target names a competency
     *                     or a level the framework does not hold
     */
    public function evaluate(LearningPlan $plan, Framework $framework, Proficiencies $proficiencies): PlanProgress
    {
        $this->check($plan, $framework);

        if ($proficiencies->frameworkId !== $framework->id) {
            throw InvalidPlan::because(\sprintf('the proficiencies read the framework "%s", not "%s"', $proficiencies->frameworkId, $framework->id));
        }

        $scale = $framework->scale;
        $progress = [];

        foreach ($plan->targets as $target) {
            $proficiency = $proficiencies->of($target->competencyId);
            $required = $target->requiredLevel ?? $scale->firstProficient()->code;
            $met = null === $target->requiredLevel
                ? $proficiency->proficient
                : null !== $proficiency->level && $scale->reaches($proficiency->level, $required);

            $progress[] = new TargetProgress($target, $required, $proficiency->level, $met);
        }

        return new PlanProgress($plan->id, $progress, $plan->dueAt);
    }
}
