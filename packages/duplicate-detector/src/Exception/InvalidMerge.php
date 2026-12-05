<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Exception;

use InvalidArgumentException;

/**
 * A merge that cannot be planned: no record to merge, the same record twice, or a choice that names no record of the merge.
 */
final class InvalidMerge extends InvalidArgumentException implements DuplicateDetectorExceptionInterface
{
    public static function because(string $why): self
    {
        return new self(ucfirst($why).'.');
    }
}
