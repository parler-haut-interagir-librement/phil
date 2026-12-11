<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Application;

use Phil\Assessment\Bank\QuestionBank;
use Phil\Assessment\Exception\InvalidDocument;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Format\AssessmentDocument;
use Phil\Assessment\Import\QuestionImportProfile;
use Phil\Assessment\Import\QuestionImportTarget;
use Phil\AssessmentBundle\Application\Exception\AssessmentRefused;
use Phil\AssessmentBundle\Domain\Repository\AssessmentRepository;
use Phil\AssessmentBundle\Domain\Repository\QuestionBankRepository;
use Phil\ImportWizard\Csv\CsvRowSource;
use Phil\ImportWizard\Exception\ImportWizardException;
use Phil\ImportWizard\Exception\PlanChanged;
use Phil\ImportWizard\Import\Importer;
use Phil\ImportWizard\Import\ImportResult;
use Phil\ImportWizard\Plan\ImportPlan;
use Phil\ImportWizard\Plan\ImportPlanner;

/**
 * The administration of the bank: documents of the exchange format imported — each question and stimulus saved as a
 * new version when it differs, each assessment replaced —, and CSV files of questions previewed then imported through
 * phil/import-wizard, within the bounds of a file of questions: 1 MiB, 500 rows and 32 cells a row.
 */
final readonly class BankAdministration
{
    public function __construct(
        private QuestionBankRepository $questions,
        private AssessmentRepository $assessments,
    ) {
    }

    /**
     * @return array{questions: array<string, int>, stimuli: array<string, int>, assessments: list<string>} the version kept of each
     *
     * @throws InvalidDocument when the document cannot be read, or a question of it changes the type of one in the bank
     */
    public function importDocument(string $json): array
    {
        $document = AssessmentDocument::fromJson($json);
        $bank = new QuestionBank($this->questions);
        $report = ['questions' => [], 'stimuli' => [], 'assessments' => []];

        try {
            foreach ($document->stimuli as $stimulus) {
                $report['stimuli'][$stimulus->id] = $bank->saveStimulus($stimulus)->version;
            }

            foreach ($document->questions as $question) {
                $report['questions'][$question->id] = $bank->save($question)->version;
            }
        } catch (InvalidQuestion $invalidQuestion) {
            throw InvalidDocument::because($invalidQuestion->getMessage(), $invalidQuestion);
        }

        foreach ($document->assessments as $assessment) {
            $this->assessments->save($assessment);
            $report['assessments'][] = $assessment->id;
        }

        return $report;
    }

    /**
     * The text of a CSV file sent, read 1 MiB and one byte at most, so that a larger file never fills the memory.
     *
     * @throws AssessmentRefused when the file is larger than a file of questions, or cannot be read
     */
    public function readFile(string $path): string
    {
        $csv = is_file($path) && is_readable($path) ? file_get_contents($path, length: QuestionImportProfile::MAX_BYTES + 1) : false;

        if (false === $csv) {
            throw new AssessmentRefused(AssessmentRefused::FILE_INCOMPLETE);
        }

        return $this->bounded($csv);
    }

    /**
     * The dry run of a CSV file of questions: what the import will do with each row, and why a row is refused.
     *
     * @throws AssessmentRefused     when the file is larger than a file of questions
     * @throws ImportWizardException when the file cannot be read
     */
    public function plan(string $csv): ImportPlan
    {
        return new ImportPlanner()->plan(CsvRowSource::fromString($this->bounded($csv), limits: QuestionImportProfile::limits()), QuestionImportProfile::profile(), $this->target());
    }

    /**
     * Imports the CSV file previewed, unless it changed since the preview.
     *
     * @throws AssessmentRefused     when the file is larger than a file of questions, or the plan differs from the one previewed
     * @throws ImportWizardException when the file cannot be read
     */
    public function import(string $csv, string $fingerprint): ImportResult
    {
        try {
            return new Importer()->commit($this->plan($csv), $this->target(), $fingerprint);
        } catch (PlanChanged) {
            throw new AssessmentRefused(AssessmentRefused::PLAN_CHANGED);
        }
    }

    /**
     * @throws AssessmentRefused when the text is larger than a file of questions
     */
    private function bounded(string $csv): string
    {
        if (\strlen($csv) > QuestionImportProfile::MAX_BYTES) {
            throw new AssessmentRefused(AssessmentRefused::FILE_TOO_LARGE);
        }

        return $csv;
    }

    private function target(): QuestionImportTarget
    {
        return new QuestionImportTarget(new QuestionBank($this->questions));
    }
}
