<?php

declare(strict_types=1);

/*
 * The Code 128 encoder on bytes nobody wrote: the input is refused with InvalidBarcode when it is no ASCII or longer
 * than a Code 128 holds, or else its modules read back, by the reader of the tests, to the same text.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\Barcode\Barcode;
use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Symbology;
use Phil\Barcode\Tests\Support\Decoder;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $code = Barcode::of(Symbology::Code128, $input);
    } catch (InvalidBarcode) {
        // No ASCII, or longer than a Code 128 holds.
        return;
    }

    if (Decoder::code128($code->modules)[0] !== $input) {
        throw new LogicException('The modules do not read back to the text.');
    }
});
