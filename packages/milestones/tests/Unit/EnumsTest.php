<?php

declare(strict_types=1);

namespace Phil\Milestones\Tests\Unit;

use Phil\Milestones\CounterKind;
use Phil\Milestones\ProductionStatus;
use Phil\Milestones\RewardTerm;
use Phil\Milestones\Unlock;
use Phil\Milestones\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The values of the enumerations are stable: applications store them in columns and use them as translation keys.
 */
#[CoversClass(CounterKind::class)]
#[CoversClass(Unlock::class)]
#[CoversClass(Visibility::class)]
#[CoversClass(RewardTerm::class)]
#[CoversClass(ProductionStatus::class)]
final class EnumsTest extends TestCase
{
    public function testStoredValues(): void
    {
        self::assertSame(['amount', 'people', 'day', 'entered'], array_column(CounterKind::cases(), 'value'));
        self::assertSame(['automatic', 'by_administration'], array_column(Unlock::cases(), 'value'));
        self::assertSame(['published', 'hidden'], array_column(Visibility::cases(), 'value'));
        self::assertSame(['kept', 'until_close'], array_column(RewardTerm::cases(), 'value'));
        self::assertSame(['open', 'confirmed', 'cancelled'], array_column(ProductionStatus::cases(), 'value'));
    }
}
