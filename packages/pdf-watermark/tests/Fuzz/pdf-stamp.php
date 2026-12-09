<?php

declare(strict_types=1);

/*
 * The stamp of any bytes: it refuses them as an unreadable PDF, or returns the original bytes followed by an update
 * that reads back with the mark in the document's information. It never fails otherwise: no warning, no other error.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\PdfWatermark\Exception\UnreadablePdf;
use Phil\PdfWatermark\Mark;
use Phil\PdfWatermark\Pdf\Dictionary;
use Phil\PdfWatermark\Pdf\Document;
use Phil\PdfWatermark\Watermarker;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$watermarker = new Watermarker();
$mark = Mark::of('Fuzz · 1');

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($watermarker, $mark): void {
    try {
        $stamped = $watermarker->stamp($input, $mark);
    } catch (UnreadablePdf) {
        return;
    }

    if (!str_starts_with($stamped, $input)) {
        throw new LogicException('The stamp changed the original bytes.');
    }

    $document = Document::read($stamped);
    $information = $document->resolve($document->trailer()->get('Info'));

    if (!$information instanceof Dictionary || $information->get('Watermark') !== $mark->utf16() || [] === $document->pages()) {
        throw new LogicException('The stamped PDF does not read back with its mark.');
    }
});
