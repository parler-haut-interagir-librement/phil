<?php

declare(strict_types=1);

namespace Phil\MimeReader\Tests\Unit;

use Phil\MimeReader\MimeReader;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * How the time grows on multiparts written to be slow. Two sizes are compared rather than held to a number of seconds:
 * four times as much text takes about four times as long to a linear reading and sixteen times to a quadratic one,
 * whatever the load of the machine. No coverage is attributed: a mutant caught here makes the reading slower, not wrong.
 */
#[CoversNothing]
final class BoundaryLinearityTest extends TestCase
{
    private const float MAXIMUM_RATIO = 10.0;

    /** The time under which a reading counts as this floor, in microseconds: below it, the noise outweighs the reading. */
    private const float FLOOR = 5_000.0;

    /**
     * @return iterable<string, array{string}>
     */
    public static function bodies(): iterable
    {
        yield 'delimiters inside one line' => ['x--a'];
        yield 'delimiters followed by text' => ["\n--ax"];
        yield 'delimiters followed by spaces and text' => ["\n--a   --a"];
    }

    #[DataProvider('bodies')]
    public function testDelimitersThatCountForNothingTakeALinearTime(string $unit): void
    {
        $small = $this->time($unit, 50_000);
        $large = $this->time($unit, 200_000);

        self::assertLessThan(self::MAXIMUM_RATIO, max($large, self::FLOOR) / max($small, self::FLOOR));
    }

    private function time(string $unit, int $count): float
    {
        $raw = "Content-Type: multipart/mixed; boundary=a\n\n".str_repeat($unit, $count);
        $fastest = \PHP_FLOAT_MAX;

        for ($i = 0; $i < 3; ++$i) {
            $start = $this->processorTime();
            new MimeReader()->read($raw);
            $fastest = min($fastest, $this->processorTime() - $start);
        }

        return $fastest;
    }

    private function processorTime(): float
    {
        $usage = getrusage();
        self::assertIsArray($usage);
        $microseconds = 0.0;

        foreach (['ru_utime', 'ru_stime'] as $kind) {
            $whole = $usage[$kind.'.tv_sec'] ?? 0;
            $rest = $usage[$kind.'.tv_usec'] ?? 0;
            $microseconds += (\is_int($whole) ? $whole : 0) * 1e6 + (\is_int($rest) ? $rest : 0);
        }

        return $microseconds;
    }
}
