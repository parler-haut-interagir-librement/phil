<?php

declare(strict_types=1);

namespace Phil\Assessment\Import;

use Override;
use Phil\Assessment\Exception\InvalidRow;
use Phil\ImportWizard\Contract\RowRule;
use Phil\ImportWizard\Plan\CellError;

/**
 * The check of a whole row of the CSV file of questions in the dry run: the row is read as a question, so that a row
 * the bank would refuse is refused in the preview, with the cell at fault, before anything is written.
 */
final readonly class QuestionRowRule implements RowRule
{
    #[Override]
    public static function name(): string
    {
        return 'assessment-question';
    }

    #[Override]
    public static function fromArray(array $data): static
    {
        return new self();
    }

    #[Override]
    public function check(array $values): array
    {
        try {
            QuestionRows::question($values);
        } catch (InvalidRow $invalidRow) {
            return [CellError::refusedByTarget($invalidRow->column, $invalidRow->getMessage())];
        }

        return [];
    }

    #[Override]
    public function toArray(): array
    {
        return [];
    }
}
