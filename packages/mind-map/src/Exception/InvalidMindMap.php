<?php

declare(strict_types=1);

namespace Phil\MindMap\Exception;

use InvalidArgumentException;

/**
 * A mind map that breaks a rule, read from a file or built by the application; the message names where.
 */
final class InvalidMindMap extends InvalidArgumentException implements MindMapException
{
    public function __construct(
        public readonly string $path,
        public readonly string $reason,
    ) {
        parent::__construct('' === $path
            ? \sprintf('The mind map is invalid: %s.', $reason)
            : \sprintf('The mind map is invalid at %s: %s.', $path, $reason));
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
