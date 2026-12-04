<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Unit\Render;

use Phil\Barcode\Barcode;
use Phil\Barcode\Exception\InvalidOption;
use Phil\Barcode\Render\FitProblem;
use Phil\Barcode\Render\LabelFit;
use Phil\Barcode\Render\RenderOptions;
use Phil\Barcode\Symbology;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LabelFit::class)]
#[CoversClass(FitProblem::class)]
final class LabelFitTest extends TestCase
{
    public function testAStandardCodeFitsALargeEnoughLabel(): void
    {
        $fit = LabelFit::check(Barcode::of(Symbology::Ean13, '4006381333931'), new RenderOptions(), 40.0, 30.0);

        self::assertTrue($fit->fits());
        self::assertSame([], $fit->problems);
        self::assertEqualsWithDelta(37.29, $fit->width, 0.001);
        self::assertEqualsWithDelta(26.149, $fit->height, 0.001);
    }

    public function testAnExactFitFits(): void
    {
        $code = Barcode::of(Symbology::Ean13, '4006381333931');
        $options = new RenderOptions(barHeight: 23.0);

        self::assertTrue(LabelFit::check($code, $options, $options->width($code), $options->height($code))->fits());
    }

    public function testEveryProblemIsListed(): void
    {
        $fit = LabelFit::check(Barcode::of(Symbology::Ean13, '4006381333931'), new RenderOptions(0.2, 10.0, 5), 10.0, 5.0);

        self::assertFalse($fit->fits());
        self::assertSame([FitProblem::QuietZoneTooNarrow, FitProblem::BarsTooShort, FitProblem::ModuleTooNarrow, FitProblem::TooWide, FitProblem::TooTall], $fit->problems);
    }

    public function testEitherQuietZoneCounts(): void
    {
        $ean = Barcode::of(Symbology::Ean13, '4006381333931');

        // Seven modules are enough on the right, not on the left.
        self::assertSame([FitProblem::QuietZoneTooNarrow], LabelFit::check($ean, new RenderOptions(quietZone: 7), 100.0, 100.0)->problems);
        self::assertSame([], LabelFit::check($ean, new RenderOptions(quietZone: 11), 100.0, 100.0)->problems);
        self::assertSame([FitProblem::QuietZoneTooNarrow], LabelFit::check(Barcode::of(Symbology::Code128, 'A'), new RenderOptions(quietZone: 9), 100.0, 100.0)->problems);
    }

    public function testTheLeastHeightAndWidthPass(): void
    {
        $ean = Barcode::of(Symbology::Ean13, '4006381333931');
        $options = new RenderOptions(0.264, 69.24 * 0.264);

        self::assertSame([], LabelFit::check($ean, $options, 100.0, 100.0)->problems);
        self::assertSame([FitProblem::BarsTooShort], LabelFit::check($ean, new RenderOptions(0.264, 69.24 * 0.264 - 0.002), 100.0, 100.0)->problems);
        self::assertSame([FitProblem::ModuleTooNarrow, FitProblem::BarsTooShort], array_reverse(LabelFit::check($ean, new RenderOptions(0.263, 18.0), 100.0, 100.0)->problems));
    }

    public function testTheLabelHasASize(): void
    {
        $code = Barcode::of(Symbology::Ean8, '96385074');

        $cases = 0;
        $refused = 0;

        foreach ([[0.0, 10.0], [10.0, 0.0], [-1.0, 10.0]] as [$w, $h]) {
            ++$cases;

            try {
                LabelFit::check($code, new RenderOptions(), $w, $h);
            } catch (InvalidOption) {
                ++$refused;
            }
        }

        self::assertSame($cases, $refused);
    }

    public function testTheBarsAreMeasuredToTheThousandthOfAMillimetre(): void
    {
        $ean = Barcode::of(Symbology::Ean13, '4006381333931');
        $least = 69.24 * 0.264;

        // 18.27856 mm reads 18.279 mm, the least height; 18.2754 mm reads 18.275 mm, four thousandths short.
        self::assertSame([], LabelFit::check($ean, new RenderOptions(0.264, $least - 0.0008), 100.0, 100.0)->problems);
        self::assertSame([FitProblem::BarsTooShort], LabelFit::check($ean, new RenderOptions(0.264, $least - 0.004), 100.0, 100.0)->problems);
        self::assertSame([FitProblem::BarsTooShort], LabelFit::check($ean, new RenderOptions(0.264, $least - 0.002), 100.0, 100.0)->problems);
    }

    public function testTheSizeIsGivenToTheThousandthOfAMillimetre(): void
    {
        $fit = LabelFit::check(Barcode::of(Symbology::Ean8, '96385074'), new RenderOptions(0.2643, 20.0004, 7), 100.0, 100.0);

        // 81 modules of 0.2643 mm are 21.4083 mm; bars of 20.0004 mm under a legend of 2.643 mm, 22.6434 mm.
        self::assertSame(21.408, $fit->width);
        self::assertSame(22.643, $fit->height);
    }

    public function testTheMessageGivesTheLabel(): void
    {
        $this->expectException(InvalidOption::class);
        $this->expectExceptionMessageIsOrContains('The size of a label must be positive; got 10 × -2.5 mm.');
        LabelFit::check(Barcode::of(Symbology::Ean8, '96385074'), new RenderOptions(), 10.0, -2.5);
    }
}
