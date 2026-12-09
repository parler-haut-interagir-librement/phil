<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Exception;

use InvalidArgumentException;

/**
 * A value given to the package breaks its rules: an identifier, an address, a file or a product.
 */
final class InvalidDownload extends InvalidArgumentException implements DownloadsException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
