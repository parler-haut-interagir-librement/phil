<?php

declare(strict_types=1);

namespace Phil\EmailTemplatesBundle\Infrastructure\Twig;

use Override;
use Twig\Environment;
use Twig\Node\Expression\Binary\ConcatBinary;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\FilterExpression;
use Twig\Node\ForNode;
use Twig\Node\Node;
use Twig\Node\PrintNode;
use Twig\Node\TextNode;
use Twig\NodeVisitor\NodeVisitorInterface;

/**
 * Wraps, when a sandboxed template compiles, what can grow in `RenderBudget`'s checks: the result of each
 * concatenation and filter, each output — text of the template included, even when a block captures it — and the
 * sequence of each loop.
 */
final readonly class RenderBudgetVisitor implements NodeVisitorInterface
{
    #[Override]
    public function enterNode(Node $node, Environment $env): Node
    {
        return $node;
    }

    #[Override]
    public function leaveNode(Node $node, Environment $env): Node
    {
        if ($node instanceof ConcatBinary || $node instanceof FilterExpression) {
            return new BudgetedExpression($node, 'charge');
        }

        if ($node instanceof TextNode) {
            return new PrintNode(new BudgetedExpression(new ConstantExpression($node->getAttribute('data'), $node->getTemplateLine()), 'charge'), $node->getTemplateLine());
        }

        if ($node instanceof PrintNode && !$node->getNode('expr') instanceof BudgetedExpression) {
            $node->setNode('expr', new BudgetedExpression($node->getNode('expr'), 'charge'));
        } elseif ($node instanceof ForNode) {
            $node->setNode('seq', new BudgetedExpression($node->getNode('seq'), 'iterate'));
        }

        return $node;
    }

    /**
     * After the escaper, so that it still recognises the filters it reads, and after the sandbox, which never checks
     * these calls of the bundle's own.
     */
    #[Override]
    public function getPriority(): int
    {
        return 10;
    }
}
