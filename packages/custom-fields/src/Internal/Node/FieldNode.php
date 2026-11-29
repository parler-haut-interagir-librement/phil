<?php

declare(strict_types=1);

namespace Phil\CustomFields\Internal\Node;

/**
 * The value of another field of the same record.
 *
 * @internal
 */
final readonly class FieldNode implements NodeInterface
{
    public function __construct(
        public string $name,
    ) {
    }
}
