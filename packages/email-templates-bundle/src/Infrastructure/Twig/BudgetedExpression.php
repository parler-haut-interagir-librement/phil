<?php

declare(strict_types=1);

namespace Phil\EmailTemplatesBundle\Infrastructure\Twig;

use Override;
use Twig\Attribute\YieldReady;
use Twig\Compiler;
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Node;

/**
 * An expression whose value passes through `RenderBudget::charge()` or `RenderBudget::iterate()` when it is computed.
 */
#[YieldReady]
final class BudgetedExpression extends AbstractExpression
{
    /**
     * @param 'charge'|'iterate' $check
     */
    public function __construct(Node $expression, private readonly string $check)
    {
        parent::__construct(['expr' => $expression], [], $expression->getTemplateLine());
    }

    #[Override]
    public function compile(Compiler $compiler): void
    {
        $compiler
            ->raw('$this->env->getExtension(')
            ->string(RenderBudget::class)
            ->raw(')->'.$this->check.'(')
            ->subcompile($this->getNode('expr'))
            ->raw(')');
    }
}
