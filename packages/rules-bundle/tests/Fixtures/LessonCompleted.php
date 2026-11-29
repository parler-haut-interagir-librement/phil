<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Tests\Fixtures;

use Override;
use Phil\Rules\Evaluation\Verdict;
use Phil\Rules\Fact\FactSource;
use Phil\Rules\Operand\Operand;
use Phil\Rules\Operand\Operands;
use Phil\Rules\Operand\OperandSchema;
use Phil\Rules\Type\ConditionType;
use Phil\RulesBundle\Attribute\AsConditionType;

/**
 * A condition of course access: the person completed a lesson, read from the fact `completed_lessons`.
 */
#[AsConditionType(scopes: ['course.access'])]
final readonly class LessonCompleted implements ConditionType
{
    #[Override]
    public function name(): string
    {
        return 'lesson.completed';
    }

    #[Override]
    public function operands(): OperandSchema
    {
        return new OperandSchema(Operand::identifier('lesson'));
    }

    #[Override]
    public function evaluate(Operands $operands, FactSource $facts): Verdict
    {
        $completed = $facts->has('completed_lessons') ? $facts->get('completed_lessons') : [];

        return \is_array($completed) && \in_array($operands->string('lesson'), $completed, true)
            ? Verdict::pass('lesson.completed')
            : Verdict::fail('lesson.not-completed');
    }
}
