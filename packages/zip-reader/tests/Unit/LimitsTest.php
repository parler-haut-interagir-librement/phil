<?php

declare(strict_types=1);

namespace Phil\ZipReader\Tests\Unit;

use Phil\ZipReader\Exception\InvalidLimits;
use Phil\ZipReader\Limits;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Limits::class)]
final class LimitsTest extends TestCase
{
    public function testOneIsTheLowestLimit(): void
    {
        self::assertSame(1, new Limits(1, 1, 1, 1, 1, 1)->readBytes);
    }

    /**
     * @param array{int, int, int, int, int, int} $limits
     */
    #[DataProvider('tooLow')]
    public function testALimitBelowOneIsRefused(array $limits): void
    {
        $this->expectException(InvalidLimits::class);

        new Limits(...$limits);
    }

    /**
     * @return iterable<string, array{array{int, int, int, int, int, int}}>
     */
    public static function tooLow(): iterable
    {
        yield 'bytes of the archive' => [[0, 1, 1, 1, 1, 1]];
        yield 'entries' => [[1, 0, 1, 1, 1, 1]];
        yield 'bytes of a file' => [[1, 1, 0, 1, 1, 1]];
        yield 'bytes of the files' => [[1, 1, 1, 0, 1, 1]];
        yield 'ratio' => [[1, 1, 1, 1, 0, 1]];
        yield 'bytes read' => [[1, 1, 1, 1, 1, 0]];
    }
}
