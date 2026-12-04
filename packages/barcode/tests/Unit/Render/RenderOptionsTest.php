<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Unit\Render;

use Phil\Barcode\Barcode;
use Phil\Barcode\Exception\InvalidOption;
use Phil\Barcode\Render\RenderOptions;
use Phil\Barcode\Symbology;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RenderOptions::class)]
final class RenderOptionsTest extends TestCase
{
    public function testTheDefaultsAreTheStandards(): void
    {
        $o = new RenderOptions();
        $ean = Barcode::of(Symbology::Ean13, '4006381333931');

        self::assertSame([11, 7], $o->quietZones($ean));
        self::assertEqualsWithDelta(22.849, $o->barHeight($ean), 0.001);
        self::assertEqualsWithDelta(2.64, $o->fontSize(), 0.0001);
        self::assertEqualsWithDelta(3.3, $o->textBand(), 0.0001);
        self::assertSame(0.0, $o->topBand($ean));
        self::assertEqualsWithDelta(113 * 0.33, $o->width($ean), 0.0001);
        self::assertEqualsWithDelta(22.849 + 3.3, $o->height($ean), 0.001);
        self::assertCount(13, $o->legend($ean));
    }

    public function testACode128IsHalfAnInchHighAtLeast(): void
    {
        $o = new RenderOptions(0.25);
        $short = Barcode::of(Symbology::Code128, 'A');
        $long = Barcode::of(Symbology::Code128, str_repeat('Ab', 60));

        self::assertSame(12.7, $o->barHeight($short));
        self::assertEqualsWithDelta(0.15 * 0.25 * ($long->width() + 20), $o->barHeight($long), 0.0001);
        self::assertGreaterThan(12.7, $o->barHeight($long));
    }

    public function testTheChosenSizes(): void
    {
        $o = new RenderOptions(0.5, 30.0, 3, false, 4.0, '#112233', '#FFEEDD');
        $ean = Barcode::of(Symbology::Isbn13, '9780306406157');

        self::assertSame([3, 3], $o->quietZones($ean));
        self::assertSame(30.0, $o->barHeight($ean));
        self::assertSame(4.0, $o->fontSize());
        self::assertSame(0.0, $o->textBand());
        self::assertSame(0.0, $o->topBand($ean));
        self::assertSame([], $o->legend($ean));
        self::assertSame(101 * 0.5, $o->width($ean));
        self::assertSame(30.0, $o->height($ean));
    }

    public function testTheIsbnLineTakesABandOverTheBars(): void
    {
        $o = new RenderOptions(fontSize: 2.0);
        $isbn = Barcode::of(Symbology::Isbn13, '9780306406157');

        self::assertSame(2.5, $o->topBand($isbn));
        self::assertEqualsWithDelta(2.5 + 22.849 + 2.5, $o->height($isbn), 0.001);
    }

    public function testASmallModuleKeepsAReadableFont(): void
    {
        self::assertSame(1.5, new RenderOptions(0.15)->fontSize());
        self::assertEqualsWithDelta(1.6, new RenderOptions(0.2)->fontSize(), 0.0001);
    }

    public function testTheBounds(): void
    {
        $cases = 0;
        $refused = 0;

        foreach ([
            static fn (): RenderOptions => new RenderOptions(0.09),
            static fn (): RenderOptions => new RenderOptions(2.01),
            static fn (): RenderOptions => new RenderOptions(barHeight: 1.99),
            static fn (): RenderOptions => new RenderOptions(barHeight: 200.01),
            static fn (): RenderOptions => new RenderOptions(quietZone: -1),
            static fn (): RenderOptions => new RenderOptions(quietZone: 51),
            static fn (): RenderOptions => new RenderOptions(fontSize: 0.99),
            static fn (): RenderOptions => new RenderOptions(fontSize: 20.01),
            static fn (): RenderOptions => new RenderOptions(dark: 'black'),
            static fn (): RenderOptions => new RenderOptions(light: '#fff'),
            static fn (): RenderOptions => new RenderOptions(light: "#ffffff\n"),
        ] as $build) {
            ++$cases;

            try {
                $build();
            } catch (InvalidOption) {
                ++$refused;
            }
        }

        self::assertSame($cases, $refused);

        $edges = new RenderOptions(0.1, 2.0, 0, true, 1.0);
        self::assertSame(0.1, $edges->moduleWidth);
        self::assertSame(2.0, new RenderOptions(2.0, 200.0, 50, true, 20.0)->moduleWidth);
    }

    public function testTheMessageQuotesTheColour(): void
    {
        $this->expectException(InvalidOption::class);
        $this->expectExceptionMessageIsOrContains('The light colour must be a colour written #rrggbb; got "white".');
        new RenderOptions(light: 'white');
    }
}
