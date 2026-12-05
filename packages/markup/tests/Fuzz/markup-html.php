<?php

declare(strict_types=1);

/*
 * The HTML reader on inputs nobody wrote, under a tight budget of table cells: a reader of a written format never
 * throws, whatever it reads — its inline drawings purified and given to a store that takes them all —, but for a source
 * whose tables hold more cells than its budget, and the tables of a source it reads never hold more.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\Markup\Contract\ExtractedElementStore;
use Phil\Markup\Reader\Html\HtmlReader;
use Phil\Markup\Reader\Reading;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$store = new class implements ExtractedElementStore {
    public function store(string $content, string $mediaType, string $name): string
    {
        return '/media/'.$name;
    }
};
$cells = require __DIR__.'/table-cells.php';

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($store, $cells): void {
    $cells(static fn (int $budget): Reading => new HtmlReader(store: $store, maxTableCells: $budget)->read($input));
});
$config->setMaxLen(4096);
