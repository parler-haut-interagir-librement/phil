<?php

declare(strict_types=1);

/*
 * An entry whose narration is any text the bundle takes, written as CSV: read back by a CSV reader, every row has its
 * seven cells, the narration comes back as written, behind a "'" when it starts like a formula, and no cell a
 * spreadsheet would run is left.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\AccountingExportBundle\Domain\Exception\InvalidEntry;
use Phil\AccountingExportBundle\Domain\ValueObject\Account;
use Phil\AccountingExportBundle\Domain\ValueObject\JournalEntry;
use Phil\AccountingExportBundle\Domain\ValueObject\Posting;
use Phil\AccountingExportBundle\Infrastructure\Format\CsvJournalFormat;
use Phil\Money\Currency;
use Phil\Money\Money;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $cad = Currency::of('CAD');

    try {
        $entry = JournalEntry::of(new DateTimeImmutable('2026-12-01'), 'po_1', $input, [
            new Posting(Account::of('Assets:Bank'), Money::of(100, $cad)),
            new Posting(Account::of('Income:Sales'), Money::of(-100, $cad)),
        ]);
    } catch (InvalidEntry) {
        return;
    }

    $stream = fopen('php://memory', 'r+');
    fwrite($stream, new CsvJournalFormat()->write([$entry]));
    rewind($stream);
    $rows = [];

    while (false !== ($row = fgetcsv($stream, escape: ''))) {
        $rows[] = $row;
    }

    if (3 !== count($rows) || CsvJournalFormat::HEADER !== $rows[0]) {
        throw new LogicException('The CSV does not read back as a header and two rows.');
    }

    foreach ([$rows[1], $rows[2]] as $row) {
        if (7 !== count($row) || CsvJournalFormat::cell($input) !== $row[6]) {
            throw new LogicException('A row does not read back its seven cells.');
        }

        foreach ($row as $cell) {
            if (1 === preg_match('/^[=+\-@\t\r]/', (string) $cell)) {
                throw new LogicException('A cell a spreadsheet would run is left.');
            }
        }
    }
});
