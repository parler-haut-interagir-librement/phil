<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Benchmark;

use Phil\Barcode\Barcode;
use Phil\Barcode\Render\SvgRenderer;
use Phil\Barcode\Scanner\ScannerInput;
use Phil\Barcode\Symbology;

/**
 * The paths a till and a label sheet take: a scan read, an EAN-13 and a GS1-128 encoded, and an SVG drawn.
 *
 * @Groups({"barcode"})
 */
final readonly class BarcodeBench
{
    private Barcode $ean;

    public function __construct()
    {
        $this->ean = Barcode::of(Symbology::Ean13, '4006381333931');
    }

    /**
     * @Revs(200)
     *
     * @Iterations(5)
     */
    public function benchReadAScan(): void
    {
        new ScannerInput()->read('0109506000134352'."10LOT42\x1D17261231");
    }

    /**
     * @Revs(200)
     *
     * @Iterations(5)
     */
    public function benchEncodeAnEan13(): void
    {
        Barcode::of(Symbology::Ean13, '400638133393');
    }

    /**
     * @Revs(200)
     *
     * @Iterations(5)
     */
    public function benchEncodeAGs1128(): void
    {
        Barcode::of(Symbology::Gs1128, '(01)09506000134352(3103)001250(10)LOT42(21)SERIAL0042');
    }

    /**
     * @Revs(200)
     *
     * @Iterations(5)
     */
    public function benchDrawAnSvg(): void
    {
        new SvgRenderer()->render($this->ean);
    }
}
