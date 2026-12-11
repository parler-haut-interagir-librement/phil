<?php

declare(strict_types=1);

namespace Phil\Assessment\Import;

use Override;
use Phil\Assessment\Bank\QuestionBank;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Exception\InvalidRow;
use Phil\ImportWizard\Contract\ImportTarget;
use Phil\ImportWizard\Import\Batch;
use Phil\ImportWizard\Plan\CellError;
use Phil\ImportWizard\Plan\NaturalKey;

/**
 * The bank as the target of phil/import-wizard: a new identifier becomes the version 1 of a question, an identifier
 * already there its next version — a corrected question, never a change in place —, and a row that does not differ from
 * the latest version adds nothing.
 */
final readonly class QuestionImportTarget implements ImportTarget
{
    public function __construct(
        private QuestionBank $bank,
    ) {
    }

    #[Override]
    public function type(): string
    {
        return QuestionImportProfile::TYPE;
    }

    #[Override]
    public function existing(string $type, array $keys): array
    {
        if (QuestionImportProfile::TYPE !== $type) {
            return [];
        }

        return array_values(array_filter($keys, fn (NaturalKey $key): bool => $this->bank->exists($key->parts[0] ?? '')));
    }

    #[Override]
    public function write(Batch $batch): array
    {
        $refused = [];

        foreach ($batch->rows as $row) {
            try {
                $this->bank->save(QuestionRows::question($row->values));
            } catch (InvalidRow $invalidRow) {
                $refused[$row->line] = [CellError::refusedByTarget($invalidRow->column, $invalidRow->getMessage())];
            } catch (InvalidQuestion) {
                $refused[$row->line] = [CellError::refusedByTarget('type', 'The bank holds this question with another type: a question of another type is another question.')];
            }
        }

        return $refused;
    }
}
