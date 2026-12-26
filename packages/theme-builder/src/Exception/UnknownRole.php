<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Exception;

use InvalidArgumentException;

/**
 * A role that the token sheets of the theme do not declare.
 */
final class UnknownRole extends InvalidArgumentException implements ThemeBuilderExceptionInterface
{
    /**
     * @param list<string> $roles
     */
    public static function named(string $role, array $roles): self
    {
        return new self(\sprintf('The sheets declare no role "%s"; they declare: %s.', $role, implode(', ', $roles)));
    }
}
