<?php

declare(strict_types=1);

/*
 * The references of merged cells and of defined names, on texts nobody wrote: each gives a range inside the sheet, or
 * none; a range written back reads as the same range, and nothing throws.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\Spreadsheet\CellRange;
use Phil\Spreadsheet\DefinedName;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    foreach ([CellRange::fromReference($input), new DefinedName('Champ', $input)->range()] as $range) {
        if ($range instanceof CellRange && CellRange::fromReference($range->reference())?->reference() !== $range->reference()) {
            throw new LogicException('A range written back reads as another range.');
        }
    }
});
// No exception is allowed: the fuzzer would otherwise take any `Exception`, the one thrown above included, for success.
$config->setAllowedExceptions([]);
$config->setMaxLen(256);
