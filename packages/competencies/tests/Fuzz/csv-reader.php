<?php

declare(strict_types=1);

/*
 * The CSV reader on files nobody wrote: whatever it reads, it gives a framework or refuses with InvalidImport, never
 * throws anything else nor warns; a framework it gives is evaluated against ratings of its first competencies without
 * throwing.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\Competencies\Exception\InvalidImport;
use Phil\Competencies\Import\CsvFrameworkReader;
use Phil\Competencies\ProficiencyCalculator;
use Phil\Competencies\Rating;
use Phil\Competencies\Scale;
use Phil\ImportWizard\Source\SourceLimits;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$reader = new CsvFrameworkReader(new SourceLimits(8192, 200, 16));
$scale = Scale::binary();
$calculator = new ProficiencyCalculator();

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($reader, $scale, $calculator): void {
    try {
        $framework = $reader->fromString($input, 'fw', 'Fuzzed', $scale);
    } catch (InvalidImport) {
        return;
    }

    $ratings = [];

    foreach (array_slice($framework->competencies(), 0, 5) as $competency) {
        $ratings[] = new Rating($competency->id, 'proficient', new DateTimeImmutable('2026-11-27T12:00:00+00:00'));
    }

    $calculator->evaluate($framework, $ratings);
});
$config->setMaxLen(8192);
