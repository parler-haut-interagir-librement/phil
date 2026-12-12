<?php

declare(strict_types=1);

/*
 * Any bytes imported as a PNG export: refused with InvalidWhiteboard, or read into a board that a new export of the
 * same image carries unchanged.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Export\PngScene;
use Phil\CollabWhiteboard\WhiteboardFile;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$png = new PngScene();

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($png): void {
    try {
        $scene = $png->extract($input);
    } catch (InvalidWhiteboard) {
        return;
    }

    if (WhiteboardFile::encode($png->extract($png->embed($input, $scene))) !== WhiteboardFile::encode($scene)) {
        throw new LogicException('A board does not come back from the image it was embedded in.');
    }
});
