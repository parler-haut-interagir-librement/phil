<?php

declare(strict_types=1);

/*
 * The reading of packages nobody wrote, as another site would send them: each input gives a package or
 * InvalidPackage, never another exception nor a warning; a package read is written again and reads back the same.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\ContentTransfer\Exception\InvalidPackage;
use Phil\ContentTransfer\PackageJson;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $package = PackageJson::decode($input);
    } catch (InvalidPackage) {
        return;
    }

    if (PackageJson::encode($package) !== PackageJson::encode(PackageJson::decode(PackageJson::encode($package)))) {
        throw new LogicException('A package read does not read back the same.');
    }
});
$config->setMaxLen(4096);
