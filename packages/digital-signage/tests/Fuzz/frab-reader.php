<?php

declare(strict_types=1);

/*
 * A schedule from another system, as XML or JSON: the reader returns a programme or refuses it with InvalidProgramme,
 * nothing else.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\DigitalSignage\Exception\InvalidProgramme;
use Phil\DigitalSignage\Frab\FrabReader;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $reader = new FrabReader();

    foreach ([$reader->readXml(...), $reader->readJson(...)] as $read) {
        try {
            $read($input);
        } catch (InvalidProgramme) {
        }
    }
});
