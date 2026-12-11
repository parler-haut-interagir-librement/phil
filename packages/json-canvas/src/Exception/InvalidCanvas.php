<?php

declare(strict_types=1);

namespace Phil\JsonCanvas\Exception;

use InvalidArgumentException;

/**
 * A canvas that breaks JSON Canvas 1.0, read from a file or built by the application; the message names the field.
 */
final class InvalidCanvas extends InvalidArgumentException implements JsonCanvasException
{
    public function __construct(
        public readonly string $path,
        public readonly string $reason,
    ) {
        parent::__construct('' === $path
            ? \sprintf('The canvas is invalid: %s.', $reason)
            : \sprintf('The canvas is invalid at %s: %s.', $path, $reason));
    }

    public static function notJson(string $why): self
    {
        return new self('', \sprintf('it is not JSON (%s)', $why));
    }

    public static function notEncodable(string $why): self
    {
        return new self('', \sprintf('it cannot be written as JSON (%s)', $why));
    }

    public static function at(string $path, string $reason): self
    {
        return new self($path, $reason);
    }

    /**
     * The same error, its path now taken from the object that holds the field.
     */
    public function within(string $path): self
    {
        if (str_starts_with($this->path, $path.'.')) {
            return $this;
        }

        return new self($path.'.'.$this->path, $this->reason);
    }
}
