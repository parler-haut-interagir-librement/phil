<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * No property of the configuration has the name asked for.
 */
final class UnknownProperty extends InvalidArgumentException implements SearchConsoleBundleException
{
    public static function named(string $name): self
    {
        return new self(\sprintf('No Search Console property is configured under the name "%s".', mb_substr($name, 0, 64)));
    }
}
