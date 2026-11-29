<?php

declare(strict_types=1);

namespace Phil\CustomFields\Internal\Node;

/**
 * `sum`, `avg`, `min` or `max` of a field of the related records, or `count` of them (without field).
 *
 * @internal
 */
final readonly class AggregateNode implements NodeInterface
{
    public function __construct(
        public string $function,
        public string $relation,
        public ?string $field,
    ) {
    }
}
