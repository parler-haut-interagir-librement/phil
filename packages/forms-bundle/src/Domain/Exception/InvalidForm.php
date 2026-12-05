<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Domain\Exception;

use InvalidArgumentException;
use Throwable;

/**
 * A form, or one of its fields, defined against the rules.
 */
final class InvalidForm extends InvalidArgumentException implements FormsException
{
    /**
     * @param Throwable|null $previous the refusal of a library, such as `phil/url`, whose message shows nothing a log
     *                                 should not keep
     */
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, previous: $previous);
    }
}
