<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Application\Exception;

use RuntimeException;

/**
 * A schema that no source gives.
 */
final class UnknownSchema extends RuntimeException implements CustomFieldsBundleExceptionInterface
{
    public static function named(string $name): self
    {
        return new self(\sprintf('No source gives the schema "%s".', $name));
    }
}
