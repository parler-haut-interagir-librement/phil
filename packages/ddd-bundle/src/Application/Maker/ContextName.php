<?php

declare(strict_types=1);

namespace Phil\DddBundle\Application\Maker;

/**
 * The snake_case form of the name of a context: its translation domain, and the folder its assets are served under.
 *
 * @internal
 */
final class ContextName
{
    public static function snakeCase(string $context): string
    {
        return strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', '_', $context));
    }
}
