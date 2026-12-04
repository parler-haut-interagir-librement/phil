<?php

declare(strict_types=1);

/*
 * The reader of layout files on texts nobody wrote, as YAML and as JSON: each is read as a layout, or refused as an
 * UnreadableLayout or by the library, never with another error.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\FieldLayout\Exception\FieldLayoutExceptionInterface;
use Phil\FieldLayoutBundle\Application\Exception\UnreadableLayout;
use Phil\FieldLayoutBundle\Infrastructure\Layout\FileLayoutSource;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$source = new FileLayoutSource([], 65_536);

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($source): void {
    foreach ([true, false] as $json) {
        try {
            $source->read('fuzz', $input, $json);
        } catch (FieldLayoutExceptionInterface|UnreadableLayout) {
            // Refused as it should be.
        }
    }
});
