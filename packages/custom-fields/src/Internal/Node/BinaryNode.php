<?php

declare(strict_types=1);

namespace Phil\CustomFields\Internal\Node;

/**
 * An arithmetic, comparison or logical operator between two operands.
 *
 * @internal
 */
final readonly class BinaryNode implements NodeInterface
{
    public function __construct(
        public string $operator,
        public NodeInterface $left,
        public NodeInterface $right,
    ) {
    }
}
