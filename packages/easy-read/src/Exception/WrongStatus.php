<?php

declare(strict_types=1);

namespace Phil\EasyRead\Exception;

use LogicException;

/**
 * The step asked does not apply to the version in its current status: revising a version under review, reviewing a
 * draft, withdrawing a version already withdrawn.
 */
final class WrongStatus extends LogicException implements EasyReadExceptionInterface
{
    public static function for(string $step, string $status): self
    {
        return new self(\sprintf('A version cannot be %s while it is "%s".', $step, $status));
    }
}
