<?php

declare(strict_types=1);

/*
 * Any bytes given as the cell of a text, integer, number or date field: refused by the field with InvalidOpenData, or
 * written to a CSV file that reads back with one header and one row of four cells, the text as given unless a
 * spreadsheet would run it as a formula, then behind an apostrophe.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\OpenData\Csv;
use Phil\OpenData\Exception\InvalidOpenData;
use Phil\OpenData\Field;
use Phil\OpenData\FieldType;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$fields = [
    new Field('text', FieldType::String, 'Text'),
    new Field('whole', FieldType::Integer, 'Whole'),
    new Field('amount', FieldType::Number, 'Amount'),
    new Field('day', FieldType::Date, 'Day'),
];

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($fields): void {
    $cells = [];

    foreach ($fields as $field) {
        try {
            $cells[] = $field->cell($input);
        } catch (InvalidOpenData) {
            $cells[] = '';
            continue;
        }

        if (end($cells) !== $input) {
            throw new LogicException(sprintf('The %s field changed a cell it accepted.', $field->type->value));
        }
    }

    $stream = fopen('php://memory', 'w+');
    fwrite($stream, Csv::write($fields, [$cells]));
    rewind($stream);
    $header = fgetcsv($stream, escape: '');
    $row = fgetcsv($stream, escape: '');

    if (['text', 'whole', 'amount', 'day'] !== $header || !is_array($row) || 4 !== count($row) || false !== fgetcsv($stream, escape: '')) {
        throw new LogicException('The CSV file does not read back as one header and one row of four cells.');
    }

    $expected = 1 === preg_match('/\A[=+\-@\t\r]/', $cells[0]) ? "'".$cells[0] : $cells[0];

    if ($row[0] !== $expected || array_slice($row, 1) !== array_slice($cells, 1)) {
        throw new LogicException('A cell does not read back as it was written.');
    }
});
