<?php

declare(strict_types=1);

namespace Phil\TrustLevels\Tests\Unit;

use Phil\TrustLevels\Duration;
use Phil\TrustLevels\Exception\InvalidTrustLadder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Duration::class)]
final class DurationTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function durations(): iterable
    {
        yield 'days' => ['P3D', 259_200];
        yield 'weeks' => ['P2W', 1_209_600];
        yield 'hours' => ['PT12H', 43_200];
        yield 'zero' => ['P0D', 0];
        yield 'everything' => ['P1Y1M1DT1H1M1S', 34_304_461];
        yield 'ten years of 366 days' => ['P3660D', 316_224_000];
    }

    #[DataProvider('durations')]
    public function testADurationIsReadInIso8601(string $duration, int $seconds): void
    {
        self::assertSame($seconds, Duration::seconds(Duration::of($duration)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'empty' => [''];
        yield 'P alone' => ['P'];
        yield 'T without time' => ['PT'];
        yield 'T alone after a date' => ['P1DT'];
        yield 'no unit' => ['P3'];
        yield 'negative' => ['-P3D'];
        yield 'lowercase' => ['p3d'];
        yield 'six digits' => ['P123456D'];
        yield 'new line at the end' => ["P3D\n"];
        yield 'words' => ['three days'];
    }

    #[DataProvider('refused')]
    public function testAnythingElseIsRefused(string $duration): void
    {
        $this->expectException(InvalidTrustLadder::class);
        $this->expectExceptionMessageIsOrContains('A duration is written in ISO 8601, as "P3D", "P2W" or "PT12H"');

        Duration::of($duration);
    }

    public function testADurationIsAtMostTenYears(): void
    {
        $this->expectException(InvalidTrustLadder::class);
        $this->expectExceptionMessageIsOrContains('A duration is at most ten years: "P3661D" is longer.');

        Duration::of('P3661D');
    }

    public function testTheMessageShortensALongValue(): void
    {
        try {
            Duration::of(str_repeat('x', 60));
            self::fail('A long value is refused.');
        } catch (InvalidTrustLadder $invalidTrustLadder) {
            self::assertSame(\sprintf('A duration is written in ISO 8601, as "P3D", "P2W" or "PT12H": "%s…" is not.', str_repeat('x', 39)), $invalidTrustLadder->getMessage());
        }
    }
}
