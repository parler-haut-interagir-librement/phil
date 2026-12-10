<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Tests\Unit\Infrastructure;

use Phil\SearchConsole\DateRange;
use Phil\SearchConsole\Row;
use Phil\SearchConsole\SearchType;
use Phil\SearchConsoleBundle\Domain\Contract\FigureStoreInterface;
use Phil\SearchConsoleBundle\Domain\ValueObject\DayFigures;
use PHPUnit\Framework\TestCase;

/**
 * What every store does, whatever keeps the figures.
 */
abstract class FigureStoreContract extends TestCase
{
    abstract protected function store(): FigureStoreInterface;

    public function testAStoreStartsEmpty(): void
    {
        $store = $this->store();

        self::assertNull($store->lastFinalDay('site', SearchType::Web));
        self::assertSame([], $store->days('site', SearchType::Web, DateRange::of('2026-01-01', '2026-12-31')));
        self::assertSame([], $store->rows('site', SearchType::Web, '2026-12-04'));
    }

    public function testTheDaysOfARangeInTheirOrder(): void
    {
        $store = $this->store();
        $store->replaceDay('site', SearchType::Web, $this->day('2026-12-04', 4), []);
        $store->replaceDay('site', SearchType::Web, $this->day('2026-12-02', 2), []);
        $store->replaceDay('site', SearchType::Web, $this->day('2026-12-03', 3), []);
        $store->replaceDay('site', SearchType::Web, $this->day('2026-12-05', 5), []);
        $store->replaceDay('site', SearchType::Image, $this->day('2026-12-03', 30), []);
        $store->replaceDay('other', SearchType::Web, $this->day('2026-12-03', 300), []);

        self::assertEquals([$this->day('2026-12-02', 2), $this->day('2026-12-03', 3), $this->day('2026-12-04', 4)], $store->days('site', SearchType::Web, DateRange::of('2026-12-02', '2026-12-04')));
        self::assertEquals([$this->day('2026-12-03', 30)], $store->days('site', SearchType::Image, DateRange::of('2026-12-01', '2026-12-31')));
    }

    public function testADayIsReplacedWhole(): void
    {
        $store = $this->store();
        $store->replaceDay('site', SearchType::Web, $this->day('2026-12-04', 4, true), [$this->row('2026-12-04', 'cats', 3), $this->row('2026-12-04', 'dogs', 1)]);
        $store->replaceDay('site', SearchType::Web, $this->day('2026-12-04', 5), [$this->row('2026-12-04', 'birds', 5)]);

        self::assertEquals([$this->day('2026-12-04', 5)], $store->days('site', SearchType::Web, DateRange::day('2026-12-04')));
        self::assertEquals([$this->row('2026-12-04', 'birds', 5)], $store->rows('site', SearchType::Web, '2026-12-04'));
    }

    public function testTheRowsOfADayTheMostClickedFirst(): void
    {
        $store = $this->store();
        $rows = [$this->row('2026-12-04', 'dogs', 1), $this->row('2026-12-04', 'cats', 3, true), $this->row('2026-12-04', 'é/ü', 2)];
        $store->replaceDay('site', SearchType::Web, $this->day('2026-12-04', 6), $rows);
        $store->replaceDay('site', SearchType::Image, $this->day('2026-12-04', 6), [$this->row('2026-12-04', 'image', 9)]);
        $store->replaceDay('site', SearchType::Web, $this->day('2026-12-05', 6), [$this->row('2026-12-05', 'later', 9)]);

        self::assertEquals([$rows[1], $rows[2], $rows[0]], $store->rows('site', SearchType::Web, '2026-12-04'));
    }

    public function testTheLatestFinalDay(): void
    {
        $store = $this->store();
        $store->replaceDay('site', SearchType::Web, $this->day('2026-12-02', 1), []);
        $store->replaceDay('site', SearchType::Web, $this->day('2026-12-03', 1), []);
        $store->replaceDay('site', SearchType::Web, $this->day('2026-12-04', 1, true), []);
        $store->replaceDay('site', SearchType::Image, $this->day('2026-12-05', 1), []);
        $store->replaceDay('other', SearchType::Web, $this->day('2026-12-05', 1), []);

        self::assertSame('2026-12-03', $store->lastFinalDay('site', SearchType::Web));
        self::assertSame('2026-12-05', $store->lastFinalDay('site', SearchType::Image));
        self::assertNull($store->lastFinalDay('site', SearchType::News));
    }

    public function testForgettingAProperty(): void
    {
        $store = $this->store();
        $store->replaceDay('site', SearchType::Web, $this->day('2026-12-04', 1), [$this->row('2026-12-04', 'cats', 1)]);
        $store->replaceDay('site', SearchType::Image, $this->day('2026-12-04', 1), []);
        $store->replaceDay('other', SearchType::Web, $this->day('2026-12-04', 1), [$this->row('2026-12-04', 'cats', 1)]);
        $store->forget('site');

        self::assertNull($store->lastFinalDay('site', SearchType::Web));
        self::assertNull($store->lastFinalDay('site', SearchType::Image));
        self::assertSame([], $store->rows('site', SearchType::Web, '2026-12-04'));
        self::assertSame('2026-12-04', $store->lastFinalDay('other', SearchType::Web));
        self::assertCount(1, $store->rows('other', SearchType::Web, '2026-12-04'));
    }

    public function testRowsOfEqualClicksComeByImpressions(): void
    {
        $store = $this->store();
        $few = new Row(['date' => '2026-12-04', 'query' => 'few'], 1, 5, 0.2, 1.0);
        $many = new Row(['date' => '2026-12-04', 'query' => 'many'], 1, 50, 0.02, 1.0);
        $store->replaceDay('site', SearchType::Web, $this->day('2026-12-04', 2), [$few, $many]);

        self::assertEquals([$many, $few], $store->rows('site', SearchType::Web, '2026-12-04'));
    }

    public function testTheRowsAreOrderedWhateverTheirOrderGiven(): void
    {
        $store = $this->store();
        $a = new Row(['query' => 'a'], 5, 10, 0.5, 1.0);
        $b = new Row(['query' => 'b'], 5, 50, 0.1, 1.0);
        $c = new Row(['query' => 'c'], 9, 90, 0.1, 1.0);
        $d = new Row(['query' => 'd'], 1, 99, 0.0, 1.0);

        foreach ([[$a, $b, $c, $d], [$d, $c, $b, $a], [$b, $d, $a, $c], [$c, $a, $d, $b]] as $i => $rows) {
            $store->replaceDay('site', SearchType::Web, $this->day('2026-12-0'.($i + 1), 1), $rows);

            self::assertEquals([$c, $b, $a, $d], $store->rows('site', SearchType::Web, '2026-12-0'.($i + 1)));
        }
    }

    protected function day(string $day, int $clicks, bool $provisional = false): DayFigures
    {
        return new DayFigures($day, $clicks, $clicks * 10, 0.1, 2.5, $provisional);
    }

    protected function row(string $day, string $query, int $clicks, bool $provisional = false): Row
    {
        return new Row(['date' => $day, 'query' => $query, 'page' => 'https://example.com/a?b=c'], $clicks, $clicks * 10, 0.1, 3.25, $provisional);
    }
}
