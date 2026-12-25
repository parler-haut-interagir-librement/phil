<?php

declare(strict_types=1);

namespace Phil\Credits\Exception;

use InvalidArgumentException;

/**
 * Credits, a part of them or their stored form that break a rule; the message names where.
 */
final class InvalidCredits extends InvalidArgumentException implements CreditsException
{
    public function __construct(
        public readonly string $path,
        public readonly string $reason,
    ) {
        parent::__construct('' === $path
            ? \sprintf('The credits are invalid: %s.', $reason)
            : \sprintf('The credits are invalid at %s: %s.', $path, $reason));
    }

    public static function at(string $path, string $reason): self
    {
        return new self($path, $reason);
    }

    public static function because(string $reason): self
    {
        return new self('', $reason);
    }
}
