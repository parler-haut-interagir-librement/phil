<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle\Domain\Exception;

use InvalidArgumentException;

final class InvalidVaryHeader extends InvalidArgumentException
{
    public static function named(string $header): self
    {
        return new self(\sprintf('A response varies by a header name — letters, digits and "-", at most 64 — or by "*"; "%s" is not one.', $header));
    }
}
