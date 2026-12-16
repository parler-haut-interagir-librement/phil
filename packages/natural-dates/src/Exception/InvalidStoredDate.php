<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Exception;

use InvalidArgumentException;

/**
 * A stored confirmed date that breaks a rule, with the key at fault.
 */
final class InvalidStoredDate extends InvalidArgumentException implements NaturalDatesException
{
    public function __construct(
        public readonly string $key,
        public readonly string $reason,
    ) {
        parent::__construct(\sprintf('The stored date is invalid at "%s": %s.', $key, $reason));
    }
}
