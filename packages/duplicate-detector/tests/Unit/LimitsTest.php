<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Tests\Unit;

use Phil\DuplicateDetector\Exception\InvalidConfiguration;
use Phil\DuplicateDetector\Exception\LimitReached;
use Phil\DuplicateDetector\Limits;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Limits::class)]
#[CoversClass(InvalidConfiguration::class)]
#[CoversClass(LimitReached::class)]
final class LimitsTest extends TestCase
{
    public function testTheDefaults(): void
    {
        $limits = new Limits();

        self::assertSame([1000, 100_000, 500, 200_000, 20], [$limits->valueLength, $limits->records, $limits->blockSize, $limits->pairs, $limits->merge]);
    }

    public function testOneIsTheSmallestBound(): void
    {
        $limits = new Limits(1, 1, 1, 1, 1);

        self::assertSame([1, 1, 1, 1, 1], [$limits->valueLength, $limits->records, $limits->blockSize, $limits->pairs, $limits->merge]);
    }

    /**
     * @return iterable<string, array{array{int, int, int, int, int}, string}>
     */
    public static function refused(): iterable
    {
        yield 'value length' => [[0, 1, 1, 1, 1], 'The bound valueLength is at least 1; got 0.'];
        yield 'records' => [[1, 0, 1, 1, 1], 'The bound records is at least 1; got 0.'];
        yield 'block size' => [[1, 1, -1, 1, 1], 'The bound blockSize is at least 1; got -1.'];
        yield 'pairs' => [[1, 1, 1, 0, 1], 'The bound pairs is at least 1; got 0.'];
        yield 'merge' => [[1, 1, 1, 1, 0], 'The bound merge is at least 1; got 0.'];
    }

    /**
     * @param array{int, int, int, int, int} $bounds
     */
    #[DataProvider('refused')]
    public function testABoundBelowOneIsRefused(array $bounds, string $message): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIsOrContains($message);

        new Limits(...$bounds);
    }

    public function testTheMessageOfTheBoundOnRecords(): void
    {
        self::assertSame('More than 3 records were given in one call; read them by smaller sets or raise Limits::$records.', LimitReached::records(3)->getMessage());
    }
}
