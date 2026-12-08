<?php

declare(strict_types=1);

namespace Phil\TextDiff\Exception;

use LogicException;
use Phil\TextDiff\Merge;

/**
 * A merge was asked for its text while the two sides still disagree on a stretch of the base.
 */
final class UnresolvedConflict extends LogicException implements TextDiffException
{
    public static function in(Merge $merge): self
    {
        return new self(\sprintf('The merge has %d conflict(s): resolve them, or read its chunks.', \count($merge->conflicts())));
    }
}
