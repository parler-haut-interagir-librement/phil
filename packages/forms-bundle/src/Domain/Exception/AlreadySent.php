<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Domain\Exception;

use RuntimeException;
use Throwable;

/**
 * The same page, with the same values, was sent twice at once, and the other request kept its entry first. Nothing is
 * kept twice; the entity manager that met the first entry is closed.
 */
final class AlreadySent extends RuntimeException implements FormsException
{
    public static function meanwhile(Throwable $previous): self
    {
        return new self('This page was already sent, and its entry kept.', previous: $previous);
    }
}
