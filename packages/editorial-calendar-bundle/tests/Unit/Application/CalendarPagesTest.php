<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Application;

use DateTimeImmutable;
use LogicException;
use Override;
use Phil\EditorialCalendar\AuthorId;
use Phil\EditorialCalendar\Contract\TransitionReader;
use Phil\EditorialCalendar\EditorialCalendar;
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendar\Review\Issue;
use Phil\EditorialCalendar\Transition\PlannedTransition;
use Phil\EditorialCalendar\View\Day;
use Phil\EditorialCalendar\View\Entry;
use Phil\EditorialCalendarBundle\Application\CalendarPages;
use Phil\EditorialCalendarBundle\Application\CalendarQuery;
use Phil\EditorialCalendarBundle\Application\LocalTime;
use Phil\EditorialCalendarBundle\Application\View\CalendarPage;
use Phil\EditorialCalendarBundle\Domain\CalendarWindow;
use Phil\EditorialCalendarBundle\Domain\Contract\CalendarRepository;
use Phil\EditorialCalendarBundle\Domain\IdeaContent;
use Phil\EditorialCalendarBundle\Infrastructure\Doctrine\DoctrineCalendarRepository;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\Names;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\World;
use Phil\Resource\ResourceReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CalendarPage::class)]
#[CoversClass(CalendarPages::class)]
#[CoversClass(CalendarQuery::class)]
#[CoversClass(CalendarWindow::class)]
#[CoversClass(DoctrineCalendarRepository::class)]
#[CoversClass(IdeaContent::class)]
final class CalendarPagesTest extends TestCase
{
    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    /**
     * @param 'day'|'month'|'week' $view
     */
    #[DataProvider('periods')]
    public function testThePeriods(string $view, string $date, int $firstDay, string $first, string $last, int $column, string $previous, string $next): void
    {
        $page = $this->world->pages(firstDay: $firstDay)->calendar($this->query($view, $date));

        self::assertSame([$first, $last], [$page->period->days[0]->date, array_last($page->period->days)?->date]);
        self::assertSame([$column, $previous, $next], [$page->firstColumn(), $page->previous->date->format('Y-m-d'), $page->next->date->format('Y-m-d')]);
        self::assertSame(['2026-05-06T00:00:00-04:00', $view, $view], [$page->today->date->format('c'), $page->previous->view, $page->next->view]);
        self::assertSame('00:00', $page->previous->date->format('H:i'));
        self::assertSame(['America/Toronto', World::NOW], [$page->zone, $page->now->format('Y-m-d H:i:s T')]);
    }

    /**
     * @return iterable<string, array{'day'|'month'|'week', string, int, string, string, int, string, string}>
     */
    public static function periods(): iterable
    {
        yield 'a month of 31 days, from its last' => ['month', '2026-05-31', 1, '2026-05-01', '2026-05-31', 5, '2026-04-01', '2026-06-01'];
        yield 'a month of 28 days from a Sunday' => ['month', '2026-02-15', 1, '2026-02-01', '2026-02-28', 7, '2026-01-01', '2026-03-01'];
        yield 'the same, its weeks from Sunday' => ['month', '2026-02-15', 7, '2026-02-01', '2026-02-28', 1, '2026-01-01', '2026-03-01'];
        yield 'a month of 29 days' => ['month', '2028-02-29', 1, '2028-02-01', '2028-02-29', 2, '2028-01-01', '2028-03-01'];
        yield 'December' => ['month', '2026-12-31', 1, '2026-12-01', '2026-12-31', 2, '2026-11-01', '2027-01-01'];
        yield 'January' => ['month', '2027-01-31', 1, '2027-01-01', '2027-01-31', 5, '2026-12-01', '2027-02-01'];
        yield 'a week from Monday' => ['week', '2026-05-06', 1, '2026-05-04', '2026-05-10', 1, '2026-04-27', '2026-05-11'];
        yield 'a week from its first day' => ['week', '2026-05-04', 1, '2026-05-04', '2026-05-10', 1, '2026-04-27', '2026-05-11'];
        yield 'a week from Sunday' => ['week', '2026-05-06', 7, '2026-05-03', '2026-05-09', 1, '2026-04-26', '2026-05-10'];
        yield 'a week from Saturday' => ['week', '2026-05-06', 6, '2026-05-02', '2026-05-08', 1, '2026-04-25', '2026-05-09'];
        yield 'a day of 23 hours' => ['day', '2026-03-08', 1, '2026-03-08', '2026-03-08', 7, '2026-03-07', '2026-03-09'];
        yield 'a day of 25 hours' => ['day', '2026-11-01', 1, '2026-11-01', '2026-11-01', 7, '2026-10-31', '2026-11-02'];
        yield 'the first of January' => ['day', '2027-01-01', 1, '2027-01-01', '2027-01-01', 5, '2026-12-31', '2027-01-02'];
    }

    public function testAPageWithoutOptions(): void
    {
        $calendar = $this->createMock(CalendarRepository::class);
        $calendar->expects($this->once())->method('between')->with(self::anything(), self::anything(), 1000)->willReturn(new CalendarWindow(EditorialCalendar::of([]), [], false));
        $pages = new CalendarPages($calendar, $this->world->time, $this->world->clock);
        self::assertSame(['2026-05-04', 50], [$pages->calendar($this->query('week', '2026-05-06'))->period->days[0]->date, $pages->perPage]);
    }

    public function testABatchThatIsOutIsNotLate(): void
    {
        $batch = $this->world->batch('Batch', '2026-05-05 12:00', $this->world->item('One', ItemState::Scheduled, '2026-05-05'));
        $this->world->publications->publishBatch($batch->id, $batch->revision());
        $this->world->clock->sleep(60);

        $page = $this->world->pages()->calendar($this->query('day', '2026-05-06'));
        self::assertSame([false], array_map($page->isLate(...), $page->period->entries));
    }

    /**
     * In Santiago, 6 September 2026 starts at 1:00: what is planned on the next day at 0:30 is on that day only.
     *
     * @param 'day'|'month'|'week' $view
     * @param array<string, int>   $expected how many entries each day has
     */
    #[DataProvider('withoutMidnight')]
    public function testADayWithoutMidnightDoesNotTakeFromTheNext(string $view, string $date, array $expected): void
    {
        $this->world = new World(zone: 'America/Santiago');
        $this->world->item('Next day at 0:30', at: '2026-09-07 03:30');
        $this->world->item('That day at 1:30', at: '2026-09-06 04:30');

        $page = $this->world->pages()->calendar($this->query($view, $date));

        $counts = array_filter(array_column(array_map(static fn (Day $day): array => [$day->date, \count($day->entries)], $page->period->days), 1, 0), static fn (int $count): bool => $count > 0);
        self::assertSame($expected, $counts);
        self::assertSame('00:00', $page->next->date->format('H:i'));
    }

    /**
     * @return iterable<string, array{'day'|'month'|'week', string, array<string, int>}>
     */
    public static function withoutMidnight(): iterable
    {
        yield 'that day' => ['day', '2026-09-06', ['2026-09-06' => 1]];
        yield 'the next' => ['day', '2026-09-07', ['2026-09-07' => 1]];
        yield 'the week' => ['week', '2026-09-06', ['2026-09-06' => 1]];
        yield 'the next week' => ['week', '2026-09-07', ['2026-09-07' => 1]];
        yield 'the month' => ['month', '2026-09-15', ['2026-09-06' => 1, '2026-09-07' => 1]];
    }

    /**
     * The local day of Toronto, whose 7 May starts at 4 in UTC, with the batches and what is without a place.
     */
    public function testWhatADayHolds(): void
    {
        $this->world->item('Last minute', at: '2026-05-07 03:59:59');
        $midnight = $this->world->item('Midnight', at: '2026-05-07 04:00');
        $this->world->item('Evening', at: '2026-05-08 03:59:59');
        $this->world->item('Next midnight', at: '2026-05-08 04:00');
        $this->world->item('Withdrawn', ItemState::Withdrawn, '2026-05-07 12:00');
        $this->world->item('Nowhere');
        $this->world->batch('Batch', '2026-05-07 13:00', $this->world->item('In batch', at: '2026-05-20'));
        $this->world->batch('By hand', null, $this->world->item('Some day', at: '2026-05-07 13:00'));

        $page = $this->world->pages()->calendar($this->query('day', '2026-05-07'));
        self::assertSame(['Midnight', 'Batch', 'Evening'], $this->titles($page));
        self::assertSame([1, 2, false], [$page->unplaced, $page->batches, $page->truncated]);
        self::assertSame(1, $page->revisions[$midnight->id]);
        self::assertCount(3, $page->revisions);
        self::assertSame($midnight->id, $page->calendar->item($midnight->id)->id);
        self::assertNotSame([], $page->issues);
        self::assertFalse($page->isToday($page->period->days[0]));
    }

    public function testTheFilters(): void
    {
        $this->world->item('One', at: '2026-05-07 12:00', section: 'news');
        $this->world->item('Two', ItemState::Ready, '2026-05-07 13:00', 'bob');

        $day = new DateTimeImmutable('2026-05-07', $this->world->time->zone);

        foreach ([
            [['One', 'Two'], new CalendarQuery('day', $day)],
            [['Two'], new CalendarQuery('day', $day, new AuthorId('bob'))],
            [['One'], new CalendarQuery('day', $day, section: 'news')],
            [['Two'], new CalendarQuery('day', $day, state: ItemState::Ready)],
            [[], new CalendarQuery('day', $day, new AuthorId('bob'), 'news', ItemState::Ready)],
        ] as [$expected, $query]) {
            foreach (['day', 'week', 'month'] as $view) {
                self::assertSame($expected, $this->titles($this->world->pages()->calendar($query->with($view))));
            }
        }

        $query = new CalendarQuery('week', $day, new AuthorId('bob'), 'news', ItemState::Ready);
        self::assertSame(['view' => 'week', 'date' => '2026-05-07', 'author' => 'bob', 'section' => 'news', 'state' => 'ready'], $query->parameters());
        self::assertSame(['view' => 'day', 'date' => '2026-05-08', 'author' => 'bob', 'section' => 'news', 'state' => 'ready'], $query->with('day', $day->modify('+1 day'))->parameters());
        self::assertSame(['view' => 'day', 'date' => '2026-05-07'], new CalendarQuery('day', $day)->parameters());
    }

    public function testWhatIsLate(): void
    {
        $this->world->item('Late', at: '2026-05-06 11:59:59');
        $this->world->item('Out', ItemState::Published);
        $this->world->item('On time', at: '2026-05-06 12:00');
        $this->world->batch('Half ready', '2026-05-06 08:00', $this->world->item('A', ItemState::Scheduled, '2026-05-01'), $this->world->item('B'));

        $transitions = new class implements TransitionReader {
            #[Override]
            public function between(DateTimeImmutable $from, DateTimeImmutable $to): iterable
            {
                yield new PlannedTransition(ResourceReference::of('page', '1'), 'unpublish', World::at('2026-05-06 07:00'));
            }
        };
        $page = new CalendarPages($this->world->calendar, $this->world->time, $this->world->clock, transitions: $transitions)->calendar($this->query('day', '2026-05-06'));

        $late = array_column(array_map(static fn (Entry $entry): array => [self::title($entry), $page->isLate($entry)], $page->period->entries), 1, 0);
        self::assertEquals(['unpublish' => false, 'Half ready' => true, 'Late' => true, 'On time' => false, 'Out' => false], $late);
        self::assertTrue($page->isToday($page->period->days[0]));
    }

    public function testTodayIsBetweenItsTwoMidnights(): void
    {
        $page = $this->world->pages()->calendar($this->query('month', '2026-05-06'));
        $today = static fn (CalendarPage $page): array => array_values(array_map(static fn (Day $day): string => $day->date, array_filter($page->period->days, $page->isToday(...))));
        self::assertSame(['2026-05-06'], $today($page));

        foreach (['2026-05-07 03:59:59' => '2026-05-06', '2026-05-07 04:00' => '2026-05-07'] as $now => $day) {
            $this->world->clock->modify($now.' UTC');
            self::assertSame([$day], $today($this->world->pages()->calendar($this->query('month', '2026-05-06'))));
            self::assertSame($day.' 00:00:00', $this->world->pages()->today()->format('Y-m-d H:i:s'));
        }
    }

    /**
     * A period cut short reports no gap, which might not be one.
     */
    public function testABoundedPeriod(): void
    {
        foreach (['08:00', '09:00', '10:00'] as $time) {
            $this->world->item($time, at: '2026-05-07 '.$time);
        }

        $query = $this->query('day', '2026-05-07');
        $all = $this->world->pages(maxEntries: 3)->calendar($query);
        self::assertSame([false, 3], [$all->truncated, \count(array_filter($all->issues, static fn (Issue $issue): bool => 1 === \count($issue->items)))]);
        $cut = $this->world->pages(maxEntries: 2)->calendar($query);
        self::assertSame([true, [], ['08:00', '09:00']], [$cut->truncated, $cut->issues, $this->titles($cut)]);
    }

    public function testBatchesAreBoundedToo(): void
    {
        foreach (['08:00', '09:00', '10:00'] as $time) {
            $this->world->batch($time, '2026-05-07 '.$time, $this->world->item('Item'));
        }

        self::assertFalse($this->world->pages(maxEntries: 3)->calendar($this->query('day', '2026-05-07'))->truncated);
        $cut = $this->world->pages(maxEntries: 2)->calendar($this->query('day', '2026-05-07'));
        self::assertSame([true, ['08:00', '09:00']], [$cut->truncated, $this->titles($cut)]);
    }

    public function testTheNames(): void
    {
        $content = ResourceReference::of('article', '1');
        $idea = IdeaContent::of('0197a000-0000-7000-8000-00000000000a');
        $bare = $this->world->pages();
        self::assertSame(['ada', [], 'article:1', null, null, null], [$bare->author(new AuthorId('ada')), $bare->authorChoices(), $bare->content($content), $bare->content($idea), $bare->address($content), $bare->address($idea)]);

        $names = $this->world->pages(new Names(['ada' => 'Ada'], ['article:1' => 'Title', $idea->toString() => 'x'], ['article:1' => '/admin/1', $idea->toString() => '/x']));
        self::assertSame(['Ada', 'bob', ['ada' => 'Ada'], 'Title', null, '/admin/1', null], [$names->author(new AuthorId('ada')), $names->author(new AuthorId('bob')), $names->authorChoices(), $names->content($content), $names->content($idea), $names->address($content), $names->address($idea)]);
        self::assertSame('article:2', $names->content(ResourceReference::of('article', '2')));
        self::assertNull($names->address(ResourceReference::of('article', '2')));
    }

    #[DataProvider('addresses')]
    public function testOnlyTheAddressOfAPageIsALink(string $address, bool $accepted): void
    {
        self::assertSame($accepted ? $address : null, $this->world->pages(new Names(addresses: ['article:1' => $address]))->address(ResourceReference::of('article', '1')));
    }

    /**
     * @return iterable<array{string, bool}>
     */
    public static function addresses(): iterable
    {
        yield ['https://site.example/a', true];
        yield ['HTTP://site.example/a', true];
        yield ['/', true];
        yield ['/admin', true];
        yield ['//site.example', false];
        yield ['/\\site.example', false];
        yield ["/\t/site.example", false];
        yield ['javascript:alert(1)', false];
        yield ['x https://site.example', false];
        yield ['admin', false];
        yield ["https://site.example/\n", false];
        yield ['', false];
    }

    public function testThePagesOfAList(): void
    {
        self::assertSame([1, 1, 2, 2, 3], array_map($this->world->pages(perPage: 2)->lastPage(...), [0, 2, 3, 4, 5]));
    }

    /**
     * @param 'day'|'month'|'week' $view
     */
    private function query(string $view, string $date): CalendarQuery
    {
        return new CalendarQuery($view, new LocalTime($this->world->time->zone->getName())->day($date) ?? throw new LogicException('Not a day.'));
    }

    /**
     * @return list<string>
     */
    private function titles(CalendarPage $page): array
    {
        return array_map(self::title(...), $page->period->entries);
    }

    private static function title(Entry $entry): string
    {
        return $entry->batch->title ?? $entry->transition->transition ?? $entry->items[0]->title;
    }
}
