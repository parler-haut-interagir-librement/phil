<?php

declare(strict_types=1);

/*
 * The definition reader on layouts nobody wrote, given as JSON. The input is read as a layout or refused with
 * InvalidLayout, never anything else; a layout it reads writes a definition it reads back to the same definition, and
 * the judge decides an empty submission on it without throwing.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\FieldLayout\ArrayLayoutReader;
use Phil\FieldLayout\Exception\InvalidLayout;
use Phil\FieldLayout\LayoutJudge;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$reader = new ArrayLayoutReader();
$judge = new LayoutJudge();

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($reader, $judge): void {
    try {
        $definition = json_decode($input, true, 64, \JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        return;
    }

    if (!is_array($definition)) {
        return;
    }

    try {
        $layout = $reader->read($definition);
    } catch (InvalidLayout) {
        return;
    }

    $written = $layout->toArray();

    if ($reader->read($written)->toArray() !== $written) {
        throw new LogicException('A layout does not read back to the definition it writes.');
    }

    $judge->judge($layout, [], [], array_fill_keys($layout->context, true));
});
$config->setMaxLen(8192);
