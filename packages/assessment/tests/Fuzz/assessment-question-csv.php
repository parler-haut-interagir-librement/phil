<?php

declare(strict_types=1);

/*
 * The CSV files of questions people upload, on text nobody wrote: read within small bounds, planned by the profile of
 * the questions, each planned row read again as a question. Reading and planning return or throw an
 * ImportWizardException; each row is planned or refused, a row the dry run accepts always reads as the question of its
 * identifier, and that question written by the exchange format and read back is the same.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\Assessment\Format\QuestionFormat;
use Phil\Assessment\Import\QuestionImportProfile;
use Phil\Assessment\Import\QuestionRows;
use Phil\ImportWizard\Contract\KeyLookup;
use Phil\ImportWizard\Csv\CsvRowSource;
use Phil\ImportWizard\Exception\ImportWizardException;
use Phil\ImportWizard\Plan\ImportPlanner;
use Phil\ImportWizard\Source\SourceLimits;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$limits = new SourceLimits(8192, 64, QuestionImportProfile::MAX_CELLS);
$profile = QuestionImportProfile::profile();
$planner = new ImportPlanner();
$lookup = new class implements KeyLookup {
    public function existing(string $type, array $keys): array
    {
        return array_slice($keys, 0, intdiv(count($keys), 2));
    }
};

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($limits, $profile, $planner, $lookup): void {
    try {
        $plan = $planner->plan(CsvRowSource::fromString($input, limits: $limits), $profile, $lookup);
    } catch (ImportWizardException) {
        return;
    }

    if (count($plan->preview()) !== count($plan->rows) + count($plan->rejections)) {
        throw new LogicException('A row is both planned and refused, or neither.');
    }

    foreach ($plan->rows as $row) {
        $question = QuestionRows::question($row->values);
        $written = QuestionFormat::toArray($question);

        if ($question->id !== $row->key->parts[0] || QuestionFormat::toArray(QuestionFormat::fromArray($written)) !== $written) {
            throw new LogicException('A row the dry run accepts is not read back as its question.');
        }
    }
});
$config->setMaxLen(8192);
