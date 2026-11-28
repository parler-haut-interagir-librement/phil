<?php

declare(strict_types=1);

namespace Phil\Competencies\Plan;

use Phil\Competencies\Exception\InvalidPlan;
use Phil\Competencies\Text;

/**
 * The model of a learning plan: its name, the framework it reads, and from 1 to 500 targets, each competency once. A
 * plan made from it for a person copies its targets, and may then differ.
 */
final readonly class LearningPlanTemplate
{
    public const int MAX_NAME_BYTES = 255;

    /** @var list<Target> */
    public array $targets;

    /**
     * @param list<Target> $targets
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $frameworkId,
        array $targets,
    ) {
        foreach (['template' => $id, 'framework' => $frameworkId] as $what => $identifier) {
            $problem = Text::identifierProblem($identifier);

            if (null !== $problem) {
                throw InvalidPlan::because(\sprintf('the identifier of the %s %s', $what, $problem));
            }
        }

        $problem = Text::textProblem($name, self::MAX_NAME_BYTES, true);

        if (null !== $problem) {
            throw InvalidPlan::because(\sprintf('the name of the template "%s" %s', $id, $problem));
        }

        $this->targets = Targets::checked($targets);
    }
}
