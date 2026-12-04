<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Unit;

use Phil\Barcode\Symbology;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Symbology::class)]
final class SymbologyTest extends TestCase
{
    public function testTheLabels(): void
    {
        self::assertSame(
            ['EAN-13', 'EAN-8', 'UPC-A', 'UPC-E', 'ISBN-10', 'ISBN-13', 'Code 128', 'GS1-128'],
            array_map(static fn (Symbology $s): string => $s->label(), Symbology::cases()),
        );
        self::assertSame(Symbology::Gs1128, Symbology::from('gs1-128'));
    }

    public function testTheEanUpcFamily(): void
    {
        self::assertSame(
            [true, true, true, true, true, true, false, false],
            array_map(static fn (Symbology $s): bool => $s->isEanUpc(), Symbology::cases()),
        );
    }

    public function testTheQuietZones(): void
    {
        self::assertSame(
            [[11, 7], [7, 7], [9, 9], [9, 7], [11, 7], [11, 7], [10, 10], [10, 10]],
            array_map(static fn (Symbology $s): array => $s->quietZone(), Symbology::cases()),
        );
    }

    public function testTheNarrowestModules(): void
    {
        self::assertSame(
            [0.264, 0.264, 0.264, 0.264, 0.264, 0.264, 0.19, 0.25],
            array_map(static fn (Symbology $s): float => $s->minimumModuleWidth(), Symbology::cases()),
        );
    }

    public function testTheLeastBarHeights(): void
    {
        self::assertEqualsWithDelta(22.849, Symbology::Ean13->minimumBarHeight(0.33, 95), 0.001);
        self::assertEqualsWithDelta(22.849, Symbology::UpcA->minimumBarHeight(0.33, 95), 0.001);
        self::assertEqualsWithDelta(18.229, Symbology::Ean8->minimumBarHeight(0.33, 67), 0.001);
        self::assertEqualsWithDelta(6.35, Symbology::Code128->minimumBarHeight(0.25, 100), 0.0001);
        // 15 % of (200 + 20) modules of 0.5 mm.
        self::assertEqualsWithDelta(16.5, Symbology::Gs1128->minimumBarHeight(0.5, 200), 0.0001);
        self::assertEqualsWithDelta(6.6, Symbology::Code128->minimumBarHeight(0.2, 200), 0.0001);
    }
}
