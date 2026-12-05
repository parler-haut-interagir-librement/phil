<?php

declare(strict_types=1);

namespace Phil\PageProtection\Tests\Unit\Fixture;

use Phil\Rules\Evaluation\Verdict;
use Phil\Rules\Fact\FactSource;
use Phil\Rules\Operand\Operand;
use Phil\Rules\Operand\Operands;
use Phil\Rules\Operand\OperandSchema;
use Phil\Rules\Type\ConditionType;

/**
 * `test.counted`: passes when the fact `passes` lists the operand `key`, and counts its evaluations.
 */
final class CountingCondition implements ConditionType
{
    public int $evaluations = 0;

    public function name(): string
    {
        return 'test.counted';
    }

    public function operands(): OperandSchema
    {
        return new OperandSchema(Operand::identifier('key'));
    }

    public function evaluate(Operands $operands, FactSource $facts): Verdict
    {
        ++$this->evaluations;
        $passes = $facts->has('passes') ? $facts->get('passes') : [];
        $key = $operands->string('key');

        return \is_array($passes) && \in_array($key, $passes, true)
            ? Verdict::pass('test.counted-pass', ['key' => $key])
            : Verdict::fail('test.counted-fail', ['key' => $key]);
    }
}
