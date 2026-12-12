<?php

declare(strict_types=1);

namespace Phil\LandingPages\Exception;

use InvalidArgumentException;

/**
 * A page, a section or a stored document that breaks the format or goes past a limit: the administration's change is
 * refused whole, and the stored page stays as it was.
 */
final class InvalidLandingPage extends InvalidArgumentException implements LandingPagesException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
