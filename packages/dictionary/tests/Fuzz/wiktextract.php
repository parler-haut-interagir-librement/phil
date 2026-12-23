<?php

declare(strict_types=1);

/*
 * Any bytes given as a line of a Wiktextract dump: an entry with its attribution, or a rejection with its reason,
 * never an error.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\Dictionary\Wiktextract\WiktextractImport;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$import = new WiktextractImport('fr');

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($import): void {
    $imported = $import->read([$input]);
    if (count($imported->entries) + count($imported->rejections) > 1) {
        throw new LogicException('A line gave more than one answer.');
    }
    foreach ($imported->entries as $entry) {
        if (!str_starts_with((string) $entry->source->url, 'https://fr.wiktionary.org/wiki/')) {
            throw new LogicException('An entry does not link to its page.');
        }
    }
});
