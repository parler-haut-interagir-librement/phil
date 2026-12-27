<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Exception;

use InvalidArgumentException;

/**
 * A value the application gives is not one the library takes: a model, a limit, a match, a revision or a retention.
 */
final class InvalidConfiguration extends InvalidArgumentException implements ContentArchiveExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
