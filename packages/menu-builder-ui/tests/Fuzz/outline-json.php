<?php

declare(strict_types=1);

/*
 * The reader of stored menus on any bytes: an outline that reads as it is written, or InvalidOutline, nothing else.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\MenuBuilderUi\Domain\Exception\InvalidOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $outline = MenuOutline::fromJson($input);
    } catch (InvalidOutline) {
        return;
    }

    $json = $outline->toJson();

    if (MenuOutline::fromJson($json)->toJson() !== $json) {
        throw new LogicException('An outline does not read as it was written.');
    }
});
