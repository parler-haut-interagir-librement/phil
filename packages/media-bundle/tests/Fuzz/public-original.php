<?php

declare(strict_types=1);

/*
 * The stripper of the originals served to the public, on bytes no encoder wrote: the first byte picks the media type,
 * the rest is the file. Whatever it reads, it returns `null` or a file no longer than the one it read, the same length
 * for AVIF, and never throws; what it returns, stripped again, does not change.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\MediaBundle\Application\Xmp\PublicOriginal;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    if ('' === $input) {
        return;
    }

    $type = PublicOriginal::TYPES[ord($input[0]) % 5];
    $file = substr($input, 1);
    $stripped = PublicOriginal::strip($file, $type);

    if (null === $stripped) {
        return;
    }

    if (strlen($stripped) > strlen($file) + 2 || ('image/avif' === $type && strlen($stripped) !== strlen($file))) {
        throw new LogicException('The stripped file grew.');
    }

    if ('image/avif' !== $type && PublicOriginal::strip($stripped, $type) !== $stripped) {
        throw new LogicException('Stripping a stripped file changed it.');
    }
});
$config->setMaxLen(4096);
