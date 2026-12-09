<?php

declare(strict_types=1);

namespace Phil\ContentTransfer\Exception;

use InvalidArgumentException;

/**
 * A value given to the library is not one it takes: a malformed identifier, field, address or media file, a package
 * whose parts do not agree, a root the source site does not have, an export over its bounds, an identifier of the
 * target site that is not one.
 */
final class InvalidTransfer extends InvalidArgumentException implements ContentTransferExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
