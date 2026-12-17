<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * No room, slot, session or sign-up of the programme has the identifier asked for.
 */
final class UnknownItem extends InvalidArgumentException implements ConventionException
{
    public static function of(string $kind, string $id): self
    {
        return new self(\sprintf('The programme has no %s "%s".', $kind, mb_substr($id, 0, 64)));
    }
}
