<?php

declare(strict_types=1);

/*
 * The paths the proxy asks its client for: on any input, a TilePath or InvalidMap, never another exception; and a path
 * it accepts, resolved against a base address, stays on the host of that address, under its path, without a fragment.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\MapBundle\Domain\Exception\InvalidMap;
use Phil\MapBundle\Domain\ValueObject\TilePath;
use Uri\WhatWg\Url;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$base = Url::parse('https://base.example/tiles/');

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($base): void {
    try {
        $path = TilePath::of($input)->path(12, 2047, 4095);
    } catch (InvalidMap) {
        return;
    }

    $resolved = Url::parse($path, $base);

    if (!$resolved instanceof Url || 'base.example' !== $resolved->getAsciiHost() || 'https' !== $resolved->getScheme() || null !== $resolved->getFragment() || null !== $resolved->getUsername()) {
        throw new LogicException(sprintf('"%s" leaves the base address.', $input));
    }

    if (!str_starts_with($path, '/') && !str_starts_with($resolved->getPath(), '/tiles/')) {
        throw new LogicException(sprintf('"%s" leaves the path of the base address.', $input));
    }
});
$config->setMaxLen(4096);
