<?php

declare(strict_types=1);

namespace Phil\QrMenu\Exception;

use OutOfBoundsException;

/**
 * A change names an item, or a variant of an item, the menu lacks.
 */
final class UnknownItem extends OutOfBoundsException implements QrMenuException
{
    public function __construct(
        public readonly string $id,
    ) {
        parent::__construct(\sprintf('The menu has no item "%s".', $id));
    }
}
