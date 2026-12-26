<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Exception;

use InvalidArgumentException;

/**
 * A theme given with something else than the value of a phil-ux token.
 */
final class InvalidDeclaration extends InvalidArgumentException implements ThemeBuilderExceptionInterface
{
    public static function name(): self
    {
        return new self('A theme overrides custom properties named "--phil-…" only.');
    }

    public static function value(string $name): self
    {
        return new self(\sprintf('The value of "%s" is not one plain CSS value.', $name));
    }

    public static function tooMany(int $most): self
    {
        return new self(\sprintf('A theme overrides %d properties at most.', $most));
    }
}
