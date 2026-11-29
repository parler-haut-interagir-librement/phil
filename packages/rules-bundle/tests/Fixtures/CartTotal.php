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

/**
 * A condition of prices, for a scope other than course access.
 */
final readonly class CartTotal implements ConditionType
{
    #[Override]
    public function name(): string
    {
        return 'cart.total';
    }

    #[Override]
    public function operands(): OperandSchema
    {
        return new OperandSchema(Operand::integer('at_least', min: 0), Operand::choice('currency', ['CAD', 'EUR'], required: false));
    }

    #[Override]
    public function evaluate(Operands $operands, FactSource $facts): Verdict
    {
        $total = $facts->has('total') ? $facts->get('total') : 0;

        return \is_int($total) && $total >= $operands->int('at_least') ? Verdict::pass('cart.enough') : Verdict::fail('cart.too-low');
    }
}
