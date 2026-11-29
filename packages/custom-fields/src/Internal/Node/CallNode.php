<?php

declare(strict_types=1);

namespace Phil\CustomFields\Internal\Node;

/**
 * A function of values: `if`, `min`, `max`, `abs`, `round`, `floor`, `ceil` or `coalesce`.
 *
 * @internal
 */
final readonly class CallNode implements NodeInterface
{
    /**
     * @param list<NodeInterface> $arguments
     */
    public function __construct(
        public string $function,
        public array $arguments,
    ) {
    }
}
