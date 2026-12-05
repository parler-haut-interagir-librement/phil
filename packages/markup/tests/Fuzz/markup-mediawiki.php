<?php

declare(strict_types=1);

/*
 * The MediaWiki reader on inputs nobody wrote, under a tight budget of table cells: a reader of a written format never
 * throws, whatever it reads, but for a source whose tables hold more cells than its budget, and the tables of a source
 * it reads never hold more.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\Markup\Reader\MediaWiki\MediaWikiReader;
use Phil\Markup\Reader\Reading;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$cells = require __DIR__.'/table-cells.php';

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($cells): void {
    $cells(static fn (int $budget): Reading => new MediaWikiReader(maxTableCells: $budget)->read($input));
});
$config->setMaxLen(4096);
