<?php

declare(strict_types=1);

namespace Phil\ConsoleBundle\Tests\Unit\Infrastructure;

use Phil\ConsoleBundle\Infrastructure\Runtime\PhpMemoryGauge;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PhpMemoryGauge::class)]
final class RuntimeTest extends TestCase
{
    public function testTheMemory(): void
    {
        $gauge = new PhpMemoryGauge();
        $usage = $gauge->usage();
        $peak = $gauge->peak();

        self::assertGreaterThan(0, $usage);
        self::assertGreaterThanOrEqual($usage, $peak);
        self::assertNotSame(memory_get_usage(true), $gauge->usage());
        self::assertNotSame(memory_get_peak_usage(true), $gauge->peak());
    }
}
