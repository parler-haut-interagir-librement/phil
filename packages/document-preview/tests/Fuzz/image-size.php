<?php

declare(strict_types=1);

/*
 * The header of a page image: a size read for a PNG or a JPEG, null for anything else, never an error, and never a
 * size of zero.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\DocumentPreview\Preview\ImageFormat;
use Phil\DocumentPreview\Preview\ImageSize;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $size = ImageSize::read($input);

    if (!$size instanceof ImageSize) {
        return;
    }
    if ($size->width < 1 || $size->height < 1) {
        throw new LogicException('An image was given no size.');
    }
    if (ImageFormat::Png === $size->format && !str_starts_with($input, "\x89PNG")) {
        throw new LogicException('A file without the PNG signature was taken for a PNG.');
    }
    if (ImageFormat::Jpeg === $size->format && !str_starts_with($input, "\xFF\xD8")) {
        throw new LogicException('A file without the JPEG start marker was taken for a JPEG.');
    }
});
