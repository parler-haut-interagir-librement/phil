<?php

declare(strict_types=1);

namespace Phil\VirtualQueue\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\VirtualQueue\DailyFigures;
use Phil\VirtualQueue\DayFigures;
use Phil\VirtualQueue\Line;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DailyFigures::class)]
#[CoversClass(DayFigures::class)]
final class DailyFiguresTest extends TestCase
{
    public function testTheFiguresOfADay(): void
    {
        $line = new Line();
        $start = 1_798_300_800; // 2026-12-26T16:00:00Z

        foreach (['served', 'quiet', 'missed', 'back', 'later', 'left', 'left-called', 'waiting'] as $id) {
            $line->join($id, 1, $this->moment($start));
        }

        $line->call('served', $this->moment($start + 100));
        $line->serve('served', $this->moment($start + 150));
        $line->serve('quiet', $this->moment($start + 201));
        $line->call('missed', $this->moment($start + 400));
        $line->call('back', $this->moment($start + 400));
        $line->expire($this->moment($start + 1_100));
        $line->requeue('back');
        $line->serve('back', $this->moment($start + 5_000));
        $line->stepBack('later', 1, $this->moment($start));
        $line->serve('later', $this->moment($start + 9_000));
        $line->leave('left', $this->moment($start + 7));
        $line->call('left-called', $this->moment($start + 1_000));
        $line->leave('left-called', $this->moment($start + 1_001));

        $figures = DailyFigures::of([$line], new DateTimeZone('UTC'));

        self::assertEquals([new DayFigures('2026-12-26', 8, 4, 1, 2, 2, 1, 425, 201)], $figures);
        self::assertSame(0.2, $figures[0]->noShowShare());
        self::assertSame(
            "day,joined,served,missed,left,missed_calls,steps_back,no_show_percent,average_wait_seconds,median_wait_seconds\r\n"
            ."2026-12-26,8,4,1,2,2,1,20.0,425,201\r\n",
            DailyFigures::csv($figures),
        );
    }

    public function testTheDaysOfSeveralLinesInATimeZone(): void
    {
        $late = new Line();
        $late->join('b', 1, new DateTimeImmutable('2026-12-27T05:00:00Z'));

        $evening = new Line();
        $evening->join('a', 1, new DateTimeImmutable('2026-12-27T04:59:59Z'));

        $early = new Line();
        $early->join('a', 1, new DateTimeImmutable('2026-12-26T15:00:00Z'));

        $figures = DailyFigures::of([$late, $evening, $early], new DateTimeZone('America/Toronto'));

        self::assertEquals([new DayFigures('2026-12-26', 2, 0, 0, 0, 0, 0, null, null), new DayFigures('2026-12-27', 1, 0, 0, 0, 0, 0, null, null)], $figures);
        self::assertNull($figures[0]->noShowShare());
        self::assertStringEndsWith("\r\n2026-12-26,2,0,0,0,0,0,,,\r\n2026-12-27,1,0,0,0,0,0,,,\r\n", DailyFigures::csv($figures));
        self::assertSame([], DailyFigures::of([], new DateTimeZone('UTC')));
    }

    public function testTheAverageIsRoundedAndTheMedianIsAWaitOfTheDay(): void
    {
        foreach ([[[4, 1, 2, 4], 3, 2], [[7, 1, 2], 3, 2]] as [$waits, $average, $median]) {
            $line = new Line();

            foreach ($waits as $number => $wait) {
                $line->join('t'.$number, 1, $this->moment(0));
                $line->serve('t'.$number, $this->moment($wait));
            }

            $day = DailyFigures::of([$line], new DateTimeZone('UTC'))[0];

            self::assertSame([$average, $median], [$day->averageWait, $day->medianWait]);
        }
    }

    private function moment(int $timestamp): DateTimeImmutable
    {
        return new DateTimeImmutable('@'.$timestamp);
    }
}
