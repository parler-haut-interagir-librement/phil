<?php

declare(strict_types=1);

namespace Phil\Competencies\Plan;

use Phil\Competencies\Exception\InvalidPlan;
use Phil\Competencies\Text;

/**
 * A competency a plan aims at, and the level it asks for: a level of the framework's scale, or, when none is given,
 * proficiency, whatever the level. The level a person holds and the level a plan asks for are distinct: a plan may ask
 * for more than proficiency.
 */
final readonly class Target
{
    public function __construct(
        public string $competencyId,
        public ?string $requiredLevel = null,
    ) {
        foreach (['competency' => $competencyId, 'required level' => $requiredLevel] as $what => $identifier) {
            $problem = null === $identifier ? null : Text::identifierProblem($identifier);

            if (null !== $problem) {
                throw InvalidPlan::because(\sprintf('the identifier of the %s of a target %s', $what, $problem));
            }
        }
    }
}
