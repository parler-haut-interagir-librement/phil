<?php

declare(strict_types=1);

namespace Phil\TrustLevels\Tests\Unit;

use DateInterval;
use DateTimeImmutable;
use Phil\TrustLevels\Activity;
use Phil\TrustLevels\Exception\InvalidTrustLadder;
use Phil\TrustLevels\Level;
use Phil\TrustLevels\Requirement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Level::class)]
final class LevelTest extends TestCase
{
    public function testTheRequirementsToKeepDefaultToThoseToReach(): void
    {
        $requires = [Requirement::atLeast('posts', 10)];
        $level = new Level('member', $requires);

        self::assertSame('member', $level->name);
        self::assertSame($requires, $level->requires);
        self::assertSame($requires, $level->keeps);
        self::assertFalse($level->manual);
        self::assertNull($level->grace);
    }

    public function testLowerRequirementsLeaveAMargin(): void
    {
        $level = new Level('member', [Requirement::atLeast('posts', 10)], [Requirement::atLeast('posts', 8)], grace: new DateInterval('P7D'));
        $now = new DateTimeImmutable('2026-12-01');
        $nine = new Activity($now, ['posts' => 9]);

        self::assertFalse($level->isReachedBy($nine, $now));
        self::assertTrue($level->isKeptBy($nine, $now));
        self::assertTrue($level->isReachedBy(new Activity($now, ['posts' => 10]), $now));
        self::assertFalse($level->isKeptBy(new Activity($now, ['posts' => 7]), $now));
        self::assertSame('P7D', $level->grace?->format('P%dD'));
    }

    public function testEveryRequirementMustHold(): void
    {
        $level = new Level('member', [Requirement::atLeast('posts', 1), Requirement::atMost('reports', 0)], [Requirement::atLeast('posts', 1), Requirement::atMost('reports', 0)]);
        $now = new DateTimeImmutable('2026-12-01');

        self::assertTrue($level->isReachedBy(new Activity($now, ['posts' => 1]), $now));
        self::assertFalse($level->isReachedBy(new Activity($now, ['posts' => 1, 'reports' => 1]), $now));
        self::assertFalse($level->isKeptBy(new Activity($now, ['posts' => 1, 'reports' => 1]), $now));
        self::assertFalse($level->isKeptBy(new Activity($now, ['reports' => 0]), $now));
        self::assertTrue(new Level('open')->isReachedBy(new Activity($now), $now));
    }

    public function testSixteenRequirementsAtTheMost(): void
    {
        $sixteen = array_fill(0, 16, Requirement::atLeast('posts', 1));
        self::assertCount(16, new Level('member', $sixteen, $sixteen)->requires);

        foreach ([[[...$sixteen, Requirement::atLeast('posts', 1)], null], [[], [...$sixteen, Requirement::atLeast('posts', 1)]]] as [$requires, $keeps]) {
            try {
                new Level('member', $requires, $keeps);
                self::fail('Seventeen requirements are refused.');
            } catch (InvalidTrustLadder $refused) {
                self::assertSame('The level "member" lists at most 16 requirements to reach it and 16 to keep it.', $refused->getMessage());
            }
        }
    }

    public function testAManualLevelHasNoRequirementsAndNoGrace(): void
    {
        self::assertTrue(new Level('leader', manual: true)->manual);

        foreach ([
            [[Requirement::atLeast('posts', 1)], null, null],
            [[], [Requirement::atLeast('posts', 1)], null],
            [[], null, new DateInterval('P1D')],
        ] as [$requires, $keeps, $grace]) {
            try {
                new Level('leader', $requires, $keeps, true, $grace);
                self::fail('A manual level with conditions is refused.');
            } catch (InvalidTrustLadder $refused) {
                self::assertSame('The level "leader" is granted by hand: it has no requirements and no grace.', $refused->getMessage());
            }
        }
    }

    public function testTheNameIsAName(): void
    {
        $this->expectException(InvalidTrustLadder::class);

        new Level('Member');
    }
}
