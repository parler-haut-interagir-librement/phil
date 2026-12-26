<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Domain;

use Phil\DonationsBundle\Domain\Exception\DonationRefused;
use Phil\DonationsBundle\Domain\Fund\Fund;
use Phil\DonationsBundle\Domain\Fund\ProgressBar;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProgressBar::class)]
final class ProgressBarTest extends TestCase
{
    #[DataProvider('widths')]
    public function testTheWidth(int $value, int $target, int $width): void
    {
        self::assertSame($width, ProgressBar::width($value, $target));
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function widths(): iterable
    {
        yield 'nothing' => [0, 10_000, 0];
        yield 'a negative amount' => [-5, 10_000, 0];
        yield 'the least gift still shows' => [1, Fund::MAX_AMOUNT, 1];
        yield 'one percent, logarithmic' => [100, 10_000, 341];
        yield 'ten percent, logarithmic' => [1_000, 10_000, 1_806];
        yield 'just below thirty percent' => [2_999, 10_000, 2_999];
        yield 'thirty percent, where it turns linear' => [3_000, 10_000, 3_000];
        yield 'half, linear' => [5_000, 10_000, 5_000];
        yield 'just below the target' => [9_999, 10_000, 9_999];
        yield 'the target' => [10_000, 10_000, ProgressBar::FULL];
        yield 'the least target' => [1, 1, ProgressBar::FULL];
        yield 'far past a small target' => [1_000_000, 10, ProgressBar::FULL];
        yield 'past the target' => [25_000, 10_000, ProgressBar::FULL];
        yield 'the largest target' => [Fund::MAX_AMOUNT - 1, Fund::MAX_AMOUNT, 9_999];
    }

    public function testTheLogarithmicPartRisesToTheLinearOne(): void
    {
        $previous = 0;

        for ($value = 1; $value <= 3_000; ++$value) {
            $width = ProgressBar::width($value, 10_000);
            self::assertGreaterThanOrEqual($previous, $width);
            self::assertGreaterThanOrEqual(intdiv($value * ProgressBar::FULL, 10_000), $width);
            $previous = $width;
        }
    }

    #[DataProvider('targets')]
    public function testATargetOutOfBoundsIsRefused(int $target): void
    {
        $this->expectException(DonationRefused::class);

        ProgressBar::width(1, $target);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function targets(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
        yield 'above the largest amount' => [Fund::MAX_AMOUNT + 1];
    }
}
