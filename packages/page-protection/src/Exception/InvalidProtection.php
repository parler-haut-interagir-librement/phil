<?php

declare(strict_types=1);

namespace Phil\PageProtection\Exception;

use InvalidArgumentException;

/**
 * A value out of its bounds: a subject, a member, a reason, an end, a cascade, a level or a batch size.
 */
final class InvalidProtection extends InvalidArgumentException implements PageProtectionExceptionInterface
{
    public static function because(string $why): self
    {
        return new self(ucfirst($why).'.');
    }
}
