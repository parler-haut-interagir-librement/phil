<?php

declare(strict_types=1);

namespace Phil\CustomFields\Internal\Node;

/**
 * @internal
 */
final readonly class NumberNode implements NodeInterface
{
    public function __construct(
        public int|float $value,
    ) {
    }
}
