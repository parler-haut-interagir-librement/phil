<?php

declare(strict_types=1);

namespace Phil\Ujo\Exception;

use InvalidArgumentException;

/**
 * A document whose structure or block data breaks the model, at a path such as `blocks[2].data.level`. `$limit` is the
 * limit passed when the document holds too much of something — blocks, levels, items, characters —, null otherwise.
 */
final class InvalidDocument extends InvalidArgumentException implements UjoException
{
    private function __construct(
        string $message,
        public readonly string $path,
        public readonly ?int $limit = null,
    ) {
        parent::__construct($message);
    }

    public static function at(string $path, string $reason): self
    {
        return new self(\sprintf('The UJO document is invalid at %s: %s.', $path, $reason), $path);
    }

    public static function exceeding(string $path, string $reason, int $limit): self
    {
        return new self(\sprintf('The UJO document is invalid at %s: %s.', $path, $reason), $path, $limit);
    }
}
