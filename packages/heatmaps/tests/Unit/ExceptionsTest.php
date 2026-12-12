<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Tests\Unit;

use InvalidArgumentException;
use Phil\Heatmaps\Exception\HeatmapsException;
use Phil\Heatmaps\Exception\InvalidContribution;
use Phil\Heatmaps\Exception\InvalidHeatmapValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvalidContribution::class)]
#[CoversClass(InvalidHeatmapValue::class)]
final class ExceptionsTest extends TestCase
{
    public function testEveryExceptionIsAnInvalidArgumentOfTheLibrary(): void
    {
        foreach ([InvalidContribution::because('a'), InvalidHeatmapValue::because('a')] as $exception) {
            self::assertInstanceOf(HeatmapsException::class, $exception);
            self::assertInstanceOf(InvalidArgumentException::class, $exception);
            self::assertSame('a', $exception->getMessage());
        }
    }
}
