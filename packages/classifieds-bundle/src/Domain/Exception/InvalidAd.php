<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Exception;

use InvalidArgumentException;
use Throwable;

/**
 * An ad holds a value the site does not take; `$problem` says which kind, and `$field` names the field of the category
 * when it comes from one.
 */
final class InvalidAd extends InvalidArgumentException implements ClassifiedsException
{
    public function __construct(
        public readonly AdProblem $problem,
        string $message,
        public readonly ?string $field = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }

    public static function because(AdProblem $problem, string $message, ?Throwable $previous = null): self
    {
        return new self($problem, $message, previous: $previous);
    }

    public static function field(AdProblem $problem, string $field, string $message): self
    {
        return new self($problem, $message, $field);
    }
}
