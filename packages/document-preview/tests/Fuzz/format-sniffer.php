<?php

declare(strict_types=1);

/*
 * The first bytes of an uploaded file, read under each name: refused with null alone, never with an error, and a
 * format confirmed only when the bytes carry its signature.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\DocumentPreview\DocumentFormat;
use Phil\DocumentPreview\FormatSniffer;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    foreach (DocumentFormat::cases() as $named) {
        $format = FormatSniffer::sniff('upload.'.$named->value, $input);

        if ($format instanceof DocumentFormat && $named !== $format) {
            throw new LogicException('A file was given a format its name does not name.');
        }
        if (DocumentFormat::Pdf === $format && !str_contains(substr($input, 0, FormatSniffer::HEAD_LENGTH), '%PDF-')) {
            throw new LogicException('A file without a PDF header was taken for a PDF.');
        }
        if (null !== $format && DocumentFormat::Pdf !== $format && !str_starts_with($input, "PK\x03\x04")) {
            throw new LogicException('A file outside a ZIP archive was taken for an office document.');
        }
    }
});
