<?php

declare(strict_types=1);

/*
 * A page of events from Tabletop.Events, or anything else: the reader returns a programme or refuses it with
 * InvalidImport, nothing else.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\ConventionBundle\Domain\Exception\InvalidImport;
use Phil\ConventionBundle\Infrastructure\Import\TabletopEventsReader;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        new TabletopEventsReader(new DateTimeZone('America/Toronto'), 'CAD')->read($input);
    } catch (InvalidImport) {
    }
});
