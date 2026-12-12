<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Tests\Unit;

use Phil\Heatmaps\Exception\InvalidHeatmapValue;
use Phil\Heatmaps\SmallNumberThreshold;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SmallNumberThreshold::class)]
#[CoversClass(InvalidHeatmapValue::class)]
final class SmallNumberThresholdTest extends TestCase
{
    public function testACountMeetsTheThresholdFromItsValueUp(): void
    {
        $threshold = SmallNumberThreshold::of(2);

        self::assertSame(2, $threshold->value);
        self::assertFalse($threshold->isMetBy(1));
        self::assertTrue($threshold->isMetBy(2));
        self::assertTrue($threshold->isMetBy(3));
    }

    public function testAThresholdThatHidesNothingIsRefused(): void
    {
        $this->expectExceptionObject(InvalidHeatmapValue::because('A small-number threshold is at least 2, or it hides nothing; 1 was given.'));

        SmallNumberThreshold::of(1);
    }
}
