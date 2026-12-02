<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Unit\Infrastructure\Migration;

use Phil\TenancyDatabaseBundle\Infrastructure\Migration\RunsInProgress;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RunsInProgress::class)]
final class RunsInProgressTest extends TestCase
{
    public function testTheShutdownStopsTheRunsStillInProgressOnceAndForgetsThem(): void
    {
        $stopped = [];
        $first = RunsInProgress::begin(static function () use (&$stopped): void {
            $stopped[] = 'first';
        });
        $ended = RunsInProgress::begin(static function () use (&$stopped): void {
            $stopped[] = 'ended';
        });
        RunsInProgress::begin(static function () use (&$stopped): void {
            $stopped[] = 'last';
        });

        self::assertNotSame($first, $ended);
        self::assertSame(3, RunsInProgress::count());

        RunsInProgress::end($ended);
        self::assertSame(2, RunsInProgress::count());

        RunsInProgress::stopAll();
        RunsInProgress::stopAll();

        self::assertSame(['first', 'last'], $stopped);
        self::assertSame(0, RunsInProgress::count());
    }

    public function testARunEndedTwiceLeavesTheOthersInProgress(): void
    {
        $run = RunsInProgress::begin(static function (): void {
        });
        $other = RunsInProgress::begin(static function (): void {
        });

        RunsInProgress::end($run);
        RunsInProgress::end($run);

        self::assertSame(1, RunsInProgress::count());
        RunsInProgress::end($other);
        self::assertSame(0, RunsInProgress::count());
    }
}
