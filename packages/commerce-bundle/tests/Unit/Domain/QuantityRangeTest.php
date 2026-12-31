<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Domain;

use Phil\CommerceBundle\Domain\ValueObject\QuantityRange;
use Phil\Ddd\Exception\InvalidValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(QuantityRange::class)]
final class QuantityRangeTest extends TestCase
{
    #[TestWith([3, false])]
    #[TestWith([4, true])]
    #[TestWith([6, false])]
    #[TestWith([10, true])]
    #[TestWith([22, true])]
    #[TestWith([24, false])]
    #[TestWith([28, false])]
    public function testTheStepIsCountedFromTheMinimum(int $quantity, bool $allowed): void
    {
        self::assertSame($allowed, QuantityRange::of(4, 24, 6)->allows($quantity));
    }

    public function testTheMaximumIsAllowed(): void
    {
        self::assertTrue(QuantityRange::of(6, 60, 6)->allows(60));
    }

    public function testWithoutTermsAnyQuantityIsAllowed(): void
    {
        $range = QuantityRange::of();

        self::assertSame([1, null, 1], [$range->minimum, $range->maximum, $range->step]);
        self::assertSame([false, true, true], [$range->allows(0), $range->allows(1), $range->allows(1_000_000)]);
    }

    #[TestWith([0, null, 1])]
    #[TestWith([1, null, 0])]
    #[TestWith([6, 5, 1])]
    public function testTermsThatAllowNothingAreRefused(int $minimum, ?int $maximum, int $step): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIs('The quantities of a line start at one unit or more, in steps of one or more, up to a maximum no smaller.');

        QuantityRange::of($minimum, $maximum, $step);
    }

    public function testAMaximumMayEqualTheMinimum(): void
    {
        self::assertTrue(QuantityRange::of(6, 6)->allows(6));
    }
}
