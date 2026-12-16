<?php

declare(strict_types=1);

/*
 * The GS1 readers on bytes nobody wrote: the input is read as data, as a legend, as a Digital Link and as a scan;
 * each refuses it with InvalidBarcode or reads elements whose data and legend read back to the same elements, whose
 * suspected lost separators are elements of variable length, and that a GS1-128 holds or refuses with InvalidBarcode.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\Barcode\Barcode;
use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Gs1\DigitalLink;
use Phil\Barcode\Gs1\ElementString;
use Phil\Barcode\Scanner\ScannerInput;
use Phil\Barcode\Symbology;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    foreach ([
        static fn (): ElementString => ElementString::fromData($input),
        static fn (): ElementString => ElementString::fromHumanReadable($input),
        static fn (): ElementString => DigitalLink::fromString($input)->elements,
        static fn (): ?ElementString => new ScannerInput()->read($input)->elements,
    ] as $read) {
        try {
            $elements = $read();
        } catch (InvalidBarcode) {
            // The error the readers promise for what they cannot read.
            continue;
        }

        if (!$elements instanceof ElementString) {
            continue;
        }

        if (!ElementString::fromData($elements->data())->sameElementsAs($elements) || !ElementString::fromHumanReadable($elements->humanReadable())->sameElementsAs($elements)) {
            throw new LogicException('The elements do not read back from their data and their legend.');
        }

        foreach ($elements->suspectedLostSeparators() as $code) {
            if ($elements->element($code)?->identifier->isPredefinedLength() ?? true) {
                throw new LogicException('A lost separator is suspected after an element that needs none.');
            }
        }

        try {
            Barcode::of(Symbology::Gs1128, $elements->data());
        } catch (InvalidBarcode) {
            // More than a GS1-128 holds.
        }
    }
});
