<?php

declare(strict_types=1);

namespace Phil\TrustLevels;

/**
 * The name a member wears in one context: the same in that context at every call, and unrelated from one context to
 * another.
 */
final readonly class Pseudonym
{
    public function __construct(
        public string $handle,
        public string $context,
    ) {
    }

    public function toString(): string
    {
        return $this->handle;
    }
}
