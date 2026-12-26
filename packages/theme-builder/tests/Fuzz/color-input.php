<?php

declare(strict_types=1);

/*
 * The reader of typed colours on any bytes: a colour is read or refused with InvalidColorInput, nothing else; a colour
 * read is written as it reads again, with a lightness from 0 to 1.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\ThemeBuilder\ColorInput;
use Phil\ThemeBuilder\Exception\InvalidColorInput;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $color = ColorInput::parse($input);
    } catch (InvalidColorInput) {
        return;
    }

    $written = ColorInput::format($color);

    if ($written !== ColorInput::format(ColorInput::parse($written))) {
        throw new LogicException('A colour read is not written as it reads again.');
    }

    if ($color->lightness < 0 || $color->lightness > 1) {
        throw new LogicException('A colour read has a lightness outside 0 to 1.');
    }
});
