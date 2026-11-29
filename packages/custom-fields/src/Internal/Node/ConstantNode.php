<?php

declare(strict_types=1);

namespace Phil\CustomFields\Internal\Node;

/**
 * `true`, `false` or `null`.
 *
 * @internal
 */
final readonly class ConstantNode implements NodeInterface
{
    public function __construct(
        public ?bool $value,
    ) {
    }
}
