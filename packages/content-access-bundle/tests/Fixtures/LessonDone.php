<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Tests\Fixtures;

use Phil\Rules\Evaluation\Verdict;
use Phil\Rules\Fact\FactSource;
use Phil\Rules\Operand\Operands;
use Phil\Rules\Operand\OperandSchema;
use Phil\Rules\Type\BuiltIn\FactPresent;
use Phil\Rules\Type\ConditionType;

/**
 * A condition type of the application, named apart from the generic `fact.present`.
 */
final readonly class LessonDone implements ConditionType
{
    public function __construct(private string $name = 'lesson.done')
    {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function operands(): OperandSchema
    {
        return new FactPresent()->operands();
    }

    public function evaluate(Operands $operands, FactSource $facts): Verdict
    {
        return new FactPresent()->evaluate($operands, $facts);
    }
}
