<?php

declare(strict_types=1);

namespace Phil\AccessCodes\Exception;

use RuntimeException;

/**
 * The CSV of a created batch could not be written whole — a full disk —: the file is not to be used, and the batch still
 * holds its codes, to write again elsewhere.
 */
final class CodesNotWritten extends RuntimeException implements AccessCodesException
{
    public static function forBatch(string $batchId): self
    {
        return new self(\sprintf('The codes of batch "%s" were not all written: the file is incomplete, and the codes can be written again.', $batchId));
    }
}
