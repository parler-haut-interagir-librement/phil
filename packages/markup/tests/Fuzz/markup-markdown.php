<?php

declare(strict_types=1);

/*
 * The Markdown reader on inputs nobody wrote, under tight budgets of lines and of table cells: a reader of a written
 * format never throws, whatever it reads, but for a source holding more lines than its budget, which it always refuses,
 * and for a source whose tables hold more cells than its budget; the tables of a source it reads never hold more.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\Markup\Exception\InputTooComplex;
use Phil\Markup\Reader\Markdown\MarkdownReader;
use Phil\Markup\Reader\Reading;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$cells = require __DIR__.'/table-cells.php';

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($cells): void {
    $lines = preg_match_all('/\r\n|\r|\n/', $input) + 1;

    try {
        $cells(static fn (int $budget): Reading => new MarkdownReader(maxLines: 64, maxTableCells: $budget)->read($input));
    } catch (InputTooComplex $inputTooComplex) {
        if ($lines <= 64) {
            throw new LogicException(sprintf('A source of %d lines was refused under a budget of 64.', $lines), 0, $inputTooComplex);
        }

        return;
    }

    if ($lines > 64) {
        throw new LogicException(sprintf('A source of %d lines was read under a budget of 64.', $lines));
    }
});
$config->setMaxLen(4096);
