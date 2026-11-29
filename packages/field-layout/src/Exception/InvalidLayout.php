<?php

declare(strict_types=1);

namespace Phil\FieldLayout\Exception;

use InvalidArgumentException;
use Throwable;

/**
 * A layout that cannot be built: a name out of shape, a handle placed twice, a condition reading a later field, a
 * definition with an unknown key. The placement it concerns, when there is one, is given by its handle.
 */
final class InvalidLayout extends InvalidArgumentException implements FieldLayoutExceptionInterface
{
    public function __construct(string $message, public readonly ?string $handle = null, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function because(string $reason, ?string $handle = null, ?Throwable $previous = null): self
    {
        return new self($reason, $handle, $previous);
    }
}
