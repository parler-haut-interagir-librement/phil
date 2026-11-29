<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Application\Exception;

use RuntimeException;

/**
 * A schema name that two sources give, or a source that gives a schema under another name.
 */
final class ConflictingSchema extends RuntimeException implements CustomFieldsBundleExceptionInterface
{
    public static function givenTwice(string $name): self
    {
        return new self(\sprintf('Two sources give the schema "%s": a name belongs to one source only.', $name));
    }

    public static function misnamed(string $asked, string $given): self
    {
        return new self(\sprintf('A source asked for the schema "%s" gave the schema "%s".', $asked, $given));
    }
}
