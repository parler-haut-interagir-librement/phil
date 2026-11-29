<?php

declare(strict_types=1);

namespace Phil\CustomFields\Internal\Node;

/**
 * `-` or `not` before an operand.
 *
 * @internal
 */
final readonly class UnaryNode implements NodeInterface
{
    public function __construct(
        public string $operator,
        public NodeInterface $operand,
    ) {
    }
}
