<?php

declare(strict_types=1);

namespace Phil\FeedImport\Exception;

use InvalidArgumentException;
use Throwable;

/**
 * A source described wrongly: an empty or overlong identifier, or an address that is not a public web address.
 */
final class InvalidSource extends InvalidArgumentException implements FeedImportException
{
    public static function identifier(string $id): self
    {
        return new self(\sprintf('A source identifier holds 1 to 255 bytes, none of them a control character; %d bytes given.', \strlen($id)));
    }

    public static function address(string $shown, Throwable $previous): self
    {
        return new self(\sprintf('"%s" is not a public web address.', $shown), previous: $previous);
    }
}
