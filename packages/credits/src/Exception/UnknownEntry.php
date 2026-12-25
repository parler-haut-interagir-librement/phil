<?php

declare(strict_types=1);

namespace Phil\Credits\Exception;

use OutOfBoundsException;

/**
 * A change that names a group or an attribution the credits lack.
 */
final class UnknownEntry extends OutOfBoundsException implements CreditsException
{
    public function __construct(
        public readonly string $kind,
        public readonly string $id,
    ) {
        parent::__construct(\sprintf('The credits have no %s "%s".', $kind, $id));
    }
}
