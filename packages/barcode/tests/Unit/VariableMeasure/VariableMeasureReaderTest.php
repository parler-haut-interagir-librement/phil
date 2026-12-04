<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Unit\VariableMeasure;

use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Exception\InvalidOption;
use Phil\Barcode\Gtin;
use Phil\Barcode\VariableMeasure\Layout;
use Phil\Barcode\VariableMeasure\MeasureKind;
use Phil\Barcode\VariableMeasure\VariableMeasure;
use Phil\Barcode\VariableMeasure\VariableMeasureReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(VariableMeasureReader::class)]
#[CoversClass(Layout::class)]
#[CoversClass(VariableMeasure::class)]
final class VariableMeasureReaderTest extends TestCase
{
    private VariableMeasureReader $reader;

    private Layout $scale;

    private Layout $weight;

    private Layout $price5;

    protected function setUp(): void
    {
        $this->scale = new Layout('scale', ['2'], 'piiiiicvvvvk', MeasureKind::Price);
        $this->weight = new Layout('weight', ['20', '21'], 'ppiiiiivvvvvk', MeasureKind::Weight, 3);
        $this->price5 = new Layout('price', ['22'], 'ppiiiicvvvvvk', MeasureKind::Price);
        $discount = new Layout('discount', ['29'], 'ppiiiiivvvvvk', MeasureKind::Discount);
        $this->reader = new VariableMeasureReader($this->scale, $this->weight, $this->price5, $discount);
    }

    public function testThePriceOfAScaleLabel(): void
    {
        $measure = $this->reader->read(Gtin::fromString('212345928752'));

        self::assertInstanceOf(VariableMeasure::class, $measure);
        self::assertSame('scale', $measure->layout);
        self::assertSame(MeasureKind::Price, $measure->kind);
        self::assertSame('12345', $measure->itemReference);
        self::assertSame(2875, $measure->value);
        self::assertSame(2, $measure->decimals);
        self::assertSame('28.75', $measure->decimal());
        self::assertSame('212345928752', $measure->gtin->scanned);
        self::assertSame('212345000007', $measure->lookup->scanned);
    }

    public function testAWeightOfAnEan13(): void
    {
        $measure = $this->reader->read(Gtin::fromString('2023456012999'));

        self::assertInstanceOf(VariableMeasure::class, $measure);
        self::assertSame(MeasureKind::Weight, $measure->kind);
        self::assertSame('23456', $measure->itemReference);
        self::assertSame(1299, $measure->value);
        self::assertSame('1.299', $measure->decimal());
        self::assertSame('2023456000002', $measure->lookup->scanned);
    }

    public function testAFiveDigitPriceUnderItsCheckDigit(): void
    {
        $measure = $this->reader->read(Gtin::fromString('2212346146856'));
        self::assertInstanceOf(VariableMeasure::class, $measure);

        self::assertSame(14685, $measure->value);
        self::assertSame('146.85', $measure->decimal());
        self::assertSame('2212340000000', $measure->lookup->scanned);
    }

    public function testAWrongPriceCheckDigitIsRefused(): void
    {
        $this->expectException(InvalidBarcode::class);
        $this->expectExceptionMessageIsOrContains('6 was expected');
        $this->reader->read(Gtin::fromString('2212347146855'));
    }

    public function testADiscountLabel(): void
    {
        $measure = $this->reader->read(Gtin::fromString('2912345002503'));
        self::assertInstanceOf(VariableMeasure::class, $measure);

        self::assertSame(MeasureKind::Discount, $measure->kind);
        self::assertSame(250, $measure->value);
        self::assertSame('2.50', $measure->decimal());
    }

    public function testAnOrdinaryArticleIsNoVariableMeasure(): void
    {
        self::assertNull($this->reader->read(Gtin::fromString('4006381333931')));
        self::assertNull($this->reader->read(Gtin::fromString('036000291452')));
        self::assertNull($this->reader->read(Gtin::fromString('10614141000019')));
        self::assertNull(new VariableMeasureReader()->read(Gtin::fromString('212345928752')));
    }

    public function testTheFirstLayoutThatMatchesReads(): void
    {
        $reader = new VariableMeasureReader(new Layout('first', ['20'], 'ppiiiiivvvvvk', MeasureKind::Count, 0), $this->weight);

        self::assertSame('first', $reader->read(Gtin::fromString('2023456012999'))?->layout);
        self::assertSame('1299', $reader->read(Gtin::fromString('2023456012999'))->decimal());
    }

    public function testALabelIsWrittenAndReadsBack(): void
    {
        $gtin = $this->reader->write($this->scale, '12345', 2875);
        self::assertSame('212345928752', $gtin->scanned);

        $code = $this->reader->write($this->weight, '77', 1500, '21');
        self::assertSame('21', substr($code->scanned, 0, 2));
        self::assertSame('00077', $this->reader->read($code)?->itemReference);
        self::assertSame(1500, $this->reader->read($code)->value);

        self::assertSame('2212346146856', $this->reader->write($this->price5, '1234', 14685)->scanned);
        self::assertSame('2000077000000', substr($this->reader->write($this->weight, '77', 0)->scanned, 0, 12).'0');
        self::assertSame('99999', $this->weight->part($this->reader->write($this->weight, '1', 99999)->scanned, 'v'));
    }

    public function testWritingRefusesWhatDoesNotFit(): void
    {
        $cases = 0;
        $refused = 0;

        foreach ([
            fn (): Gtin => $this->reader->write($this->scale, '123456', 1),
            fn (): Gtin => $this->reader->write($this->scale, '', 1),
            fn (): Gtin => $this->reader->write($this->scale, '12a', 1),
            fn (): Gtin => $this->reader->write($this->scale, "1\n", 1),
            fn (): Gtin => $this->reader->write($this->scale, '1', 10000),
            fn (): Gtin => $this->reader->write($this->scale, '1', -1),
            fn (): Gtin => $this->reader->write($this->weight, '1', 1, '22'),
        ] as $write) {
            ++$cases;

            try {
                $write();
            } catch (InvalidOption) {
                ++$refused;
            }
        }

        self::assertSame($cases, $refused);
    }

    public function testTheLayoutParts(): void
    {
        self::assertSame('12345', $this->scale->part('212345928752', 'i'));
        self::assertSame('9', $this->scale->part('212345928752', 'c'));
        self::assertSame('', $this->weight->part('2023456012999', 'c'));
        self::assertSame(5, $this->scale->width('i'));
        self::assertSame(0, $this->weight->width('c'));
    }

    public function testALayoutChecksItsMaskPrefixesAndDecimals(): void
    {
        $cases = 0;
        $refused = 0;

        foreach ([
            ['m', ['2'], 'piiiiicvvvv', MeasureKind::Price, 2],
            ['m', ['20'], 'ppiiiiicvvvvvvk', MeasureKind::Price, 2],
            ['m', ['20'], 'ppiiiiiivvvkk', MeasureKind::Price, 2],
            ['m', ['20'], 'ppvvvvviiiiik', MeasureKind::Price, 2],
            ['m', ['20'], 'ppiiiiiicvvvk', MeasureKind::Price, 2],
            ['m', ['20'], 'ppiicvvvvvvvk', MeasureKind::Price, 2],
            ['m', [], 'ppiiiiivvvvvk', MeasureKind::Price, 2],
            ['m', array_fill(0, 21, '20'), 'ppiiiiivvvvvk', MeasureKind::Price, 2],
            ['m', ['2'], 'ppiiiiivvvvvk', MeasureKind::Price, 2],
            ['m', ['30'], 'ppiiiiivvvvvk', MeasureKind::Price, 2],
            ['m', ['01'], 'ppiiiiivvvvvk', MeasureKind::Price, 2],
            ['m', ['3'], 'piiiiicvvvvk', MeasureKind::Price, 2],
            ['m', ["2\n"], 'piiiiicvvvvk', MeasureKind::Price, 2],
            ['m', ['20'], 'ppiiiiivvvvvk', MeasureKind::Price, -1],
            ['m', ['20'], 'ppiiiiivvvvvk', MeasureKind::Price, 7],
            ['m', ['20'], "ppiiiiivvvvvk\n", MeasureKind::Price, 2],
        ] as [$name, $prefixes, $mask, $kind, $decimals]) {
            ++$cases;

            try {
                new Layout($name, $prefixes, $mask, $kind, $decimals);
            } catch (InvalidOption) {
                ++$refused;
            }
        }

        self::assertSame($cases, $refused);

        self::assertSame(['02', '29'], new Layout('m', ['02', '29'], 'ppiiiiivvvvvk', MeasureKind::Price, 0)->prefixes);
        self::assertCount(20, new Layout('m', array_fill(0, 20, '20'), 'ppiiiiivvvvvk', MeasureKind::Price, 6)->prefixes);
        self::assertSame('piiiicvvvvvk', new Layout('m', ['2'], 'piiiicvvvvvk', MeasureKind::Price)->mask);
        self::assertSame(MeasureKind::Price, new Layout('m', ['2'], 'piiiicvvvvvk', MeasureKind::Price)->kind);
    }

    public function testTheDecimalOfAWholeValue(): void
    {
        $measure = new VariableMeasure('n', MeasureKind::Count, Gtin::fromString('2023456012999'), Gtin::fromString('2023456000002'), '23456', 7, 0);

        self::assertSame('7', $measure->decimal());
        self::assertSame('0.07', new VariableMeasure('n', MeasureKind::Price, Gtin::fromString('2023456012999'), Gtin::fromString('2023456000002'), '23456', 7, 2)->decimal());
    }

    public function testTheMessagesOfALayoutSayWhatIsExpected(): void
    {
        $messages = [];

        foreach ([
            static fn (): Layout => new Layout('x', ['2'], 'xpiiiiivvvvk', MeasureKind::Price),
            static fn (): Layout => new Layout('x', ['2'], "piiiiivvvvk\n", MeasureKind::Price),
            static fn (): Layout => new Layout('x', ['30'], 'ppiiiiivvvvvk', MeasureKind::Price),
            static fn (): Layout => new Layout('x', ['3'], 'piiiiicvvvvk', MeasureKind::Price),
        ] as $build) {
            try {
                $build();
            } catch (InvalidOption $invalidOption) {
                $messages[] = $invalidOption->getMessage();
            }
        }

        self::assertSame([
            'The mask of a variable-measure layout must be twelve or thirteen letters: p, then i, an optional c, v, and k last; got "xpiiiiivvvvk".',
            "The mask of a variable-measure layout must be twelve or thirteen letters: p, then i, an optional c, v, and k last; got \"piiiiivvvvk\n\".",
            'The prefix of a variable-measure layout must be 2 digits, starting with 02 or 20 to 29; got "30".',
            'The prefix of a variable-measure layout must be 1 digits, starting with 2; got "3".',
        ], $messages);
    }

    public function testTheMessagesOfWritingSayWhatIsExpected(): void
    {
        $messages = [];

        foreach ([
            fn (): Gtin => $this->reader->write($this->weight, '1', 1, '29'),
            fn (): Gtin => $this->reader->write($this->weight, '123456', 1),
            fn (): Gtin => $this->reader->write($this->weight, '1', 100000),
        ] as $write) {
            try {
                $write();
            } catch (InvalidOption $invalidOption) {
                $messages[] = $invalidOption->getMessage();
            }
        }

        self::assertSame([
            'The prefix must be one of the layout\'s; got "29".',
            'The item reference must be 1 to 5 digits; got "123456".',
            'The value must be from 0 to 99999; got 100000.',
        ], $messages);
    }

    public function testLayoutsNamedAsArgumentsAreTriedInTheirOrder(): void
    {
        $reader = new VariableMeasureReader(first: $this->scale, second: $this->weight);

        self::assertSame('weight', $reader->read(Gtin::fromString($this->reader->write($this->weight, '123', 1250)->value))?->layout);
    }
}
