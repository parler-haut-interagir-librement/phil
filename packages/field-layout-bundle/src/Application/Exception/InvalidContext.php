<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Application\Exception;

use InvalidArgumentException;

/**
 * A context value the conditions cannot read: neither a scalar, null, nor a list of them; or a variable two providers
 * give.
 */
final class InvalidContext extends InvalidArgumentException implements FieldLayoutBundleExceptionInterface
{
    public static function notReadable(string $name, mixed $value): self
    {
        return new self(\sprintf('The context variable "%s" is a scalar, null or a list of them, not %s.', $name, get_debug_type($value)));
    }

    public static function providedTwice(string $name): self
    {
        return new self(\sprintf('Two providers give the context variable "%s": a variable belongs to one provider only.', $name));
    }
}
