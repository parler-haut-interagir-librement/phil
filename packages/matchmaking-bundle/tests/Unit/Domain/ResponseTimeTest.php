<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Domain;

use Phil\MatchmakingBundle\Domain\ResponseTime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(ResponseTime::class)]
final class ResponseTimeTest extends TestCase
{
    public function testFewerThanThreeDecisionsShowNothing(): void
    {
        self::assertNull(ResponseTime::of([]));
        self::assertNull(ResponseTime::of([60, 120]));
    }

    public function testTheMedianOfAnOddCountIsTheMiddleOneInAnyOrder(): void
    {
        $time = ResponseTime::of([900_000, 60, 7200]);

        self::assertSame(7200, $time?->medianSeconds);
        self::assertSame(3, $time->decisions);
    }

    public function testTheMedianOfAnEvenCountIsTheMeanOfTheTwoMiddleOnes(): void
    {
        self::assertSame(5401, ResponseTime::of([10, 3600, 7203, 99_999])?->medianSeconds);
    }

    #[TestWith([0, 1])]
    #[TestWith([1, 1])]
    #[TestWith([3600, 1])]
    #[TestWith([3601, 2])]
    #[TestWith([86_400, 24])]
    public function testHoursAreRoundedUpAndNeverZero(int $seconds, int $hours): void
    {
        self::assertSame($hours, ResponseTime::of([$seconds, $seconds, $seconds])?->hours());
    }
}
