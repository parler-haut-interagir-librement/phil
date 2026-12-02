<?php

declare(strict_types=1);

namespace Phil\TrustLevels\Tests\Unit;

use DateTimeImmutable;
use Phil\TrustLevels\Activity;
use Phil\TrustLevels\Exception\InvalidTrustLadder;
use Phil\TrustLevels\Requirement;
use Phil\TrustLevels\RequirementKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Requirement::class)]
#[CoversClass(RequirementKind::class)]
final class RequirementTest extends TestCase
{
    public function testACountAtLeastAValue(): void
    {
        $requirement = Requirement::atLeast('approved_contributions', 3);
        $now = new DateTimeImmutable('2026-12-01 10:00:00');

        self::assertSame(RequirementKind::AtLeast, $requirement->kind);
        self::assertSame('approved_contributions', $requirement->metric);
        self::assertSame(3, $requirement->value);
        self::assertNull($requirement->duration);
        self::assertFalse($requirement->isMetBy($this->activity(['approved_contributions' => 2]), $now));
        self::assertTrue($requirement->isMetBy($this->activity(['approved_contributions' => 3]), $now));
        self::assertTrue($requirement->isMetBy($this->activity(['approved_contributions' => 4]), $now));
        self::assertFalse($requirement->isMetBy($this->activity([]), $now));
    }

    public function testACountAtMostAValue(): void
    {
        $requirement = Requirement::atMost('upheld_reports', 1);
        $now = new DateTimeImmutable('2026-12-01 10:00:00');

        self::assertSame(RequirementKind::AtMost, $requirement->kind);
        self::assertTrue($requirement->isMetBy($this->activity([]), $now));
        self::assertTrue($requirement->isMetBy($this->activity(['upheld_reports' => 1]), $now));
        self::assertFalse($requirement->isMetBy($this->activity(['upheld_reports' => 2]), $now));
    }

    public function testAMembershipAtLeastThatLong(): void
    {
        $requirement = Requirement::memberFor('P7D');

        self::assertSame(RequirementKind::MemberFor, $requirement->kind);
        self::assertSame('member_for', $requirement->metric);
        self::assertSame(604_800, $requirement->value);
        self::assertNotNull($requirement->duration);
        self::assertFalse($requirement->isMetBy($this->activity([]), new DateTimeImmutable('2026-11-08 09:59:59')));
        self::assertTrue($requirement->isMetBy($this->activity([]), new DateTimeImmutable('2026-11-08 10:00:00')));
        self::assertTrue($requirement->isMetBy($this->activity([]), new DateTimeImmutable('2026-11-09 10:00:00')));
    }

    public function testTheBoundsOfACount(): void
    {
        self::assertSame(0, Requirement::atLeast('a', 0)->value);
        self::assertSame(1_000_000_000, Requirement::atMost('a', 1_000_000_000)->value);

        foreach ([-1, 1_000_000_001] as $value) {
            try {
                Requirement::atLeast('a', $value);
                self::fail('The count is out of bounds.');
            } catch (InvalidTrustLadder $refused) {
                self::assertSame('A requirement counts from 0 to 1000000000.', $refused->getMessage());
            }
        }

        $this->expectException(InvalidTrustLadder::class);
        Requirement::atMost('a', -1);
    }

    public function testTheMetricIsAName(): void
    {
        $this->expectException(InvalidTrustLadder::class);

        Requirement::atLeast('Approved', 1);
    }

    /**
     * @param array<string, int> $counts
     */
    private function activity(array $counts): Activity
    {
        return new Activity(new DateTimeImmutable('2026-11-01 10:00:00'), $counts);
    }
}
