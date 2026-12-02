<?php

declare(strict_types=1);

namespace Phil\Reputation\Tests\Unit;

use Phil\Reputation\Exception\InvalidReputationRules;
use Phil\Reputation\RecognitionKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(RecognitionKind::class)]
final class RecognitionKindTest extends TestCase
{
    public function testAKindIsCappedByDefault(): void
    {
        $kind = new RecognitionKind('helpful', 10);

        self::assertSame('helpful', $kind->name);
        self::assertSame(10, $kind->points);
        self::assertTrue($kind->capped);
        self::assertFalse(new RecognitionKind('accepted', 15, capped: false)->capped);
    }

    #[TestWith([1])]
    #[TestWith([1000])]
    public function testAKindEarnsOneToAThousandPoints(int $points): void
    {
        self::assertSame($points, new RecognitionKind('helpful', $points)->points);
    }

    #[TestWith([0])]
    #[TestWith([-10])]
    #[TestWith([1001])]
    public function testAKindNeverTakesPointsAway(int $points): void
    {
        $this->expectException(InvalidReputationRules::class);
        $this->expectExceptionMessageIsOrContains('The kind "helpful" earns 1 to 1000 points.');

        new RecognitionKind('helpful', $points);
    }

    public function testTheNameIsChecked(): void
    {
        $this->expectException(InvalidReputationRules::class);

        new RecognitionKind('Helpful', 10);
    }
}
