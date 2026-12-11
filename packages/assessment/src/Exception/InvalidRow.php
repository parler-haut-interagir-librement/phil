<?php

declare(strict_types=1);

namespace Phil\Assessment\Exception;

use RuntimeException;

/**
 * A row of the CSV file of questions that is not a question, with the column at fault — none when it is the row — and
 * a reason that never repeats a value of the row.
 */
final class InvalidRow extends RuntimeException implements AssessmentException
{
    public function __construct(
        public readonly ?string $column,
        string $reason,
    ) {
        parent::__construct($reason);
    }
}
