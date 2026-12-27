<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Application;

use DateTimeImmutable;
use Phil\EditorialCalendar\AuthorId;
use Phil\EditorialCalendar\Contract\TransitionReader;
use Phil\EditorialCalendar\Review\Review;
use Phil\EditorialCalendar\Transition\NoTransitions;
use Phil\EditorialCalendar\View\CalendarView;
use Phil\EditorialCalendarBundle\Application\Contract\AuthorDirectory;
use Phil\EditorialCalendarBundle\Application\Contract\ContentLibrary;
use Phil\EditorialCalendarBundle\Application\View\CalendarPage;
use Phil\EditorialCalendarBundle\Domain\Contract\CalendarRepository;
use Phil\EditorialCalendarBundle\Domain\IdeaContent;
use Phil\Resource\ResourceReference;
use Psr\Clock\ClockInterface;

/**
 * What the pages show.
 */
final readonly class CalendarPages
{
    public function __construct(
        private CalendarRepository $calendar,
        private LocalTime $time,
        private ClockInterface $clock,
        private Review $review = new Review(),
        private TransitionReader $transitions = new NoTransitions(),
        private ?AuthorDirectory $authors = null,
        private ?ContentLibrary $contents = null,
        private int $firstDay = 1,
        private int $maxEntries = 1000,
        public int $perPage = 50,
    ) {
    }

    public function today(): DateTimeImmutable
    {
        return $this->clock->now()->setTimezone($this->time->zone)->setTime(0, 0);
    }

    public function calendar(CalendarQuery $query): CalendarPage
    {
        [$from, $to] = $this->bounds($query);
        $window = $this->calendar->between($from, $to, $this->maxEntries);
        $view = new CalendarView($this->transitions);
        $period = match ($query->view) {
            'day' => $view->day($window->calendar, $query->date, $this->time->zone, $query->filter()),
            'week' => $view->week($window->calendar, $query->date, $this->time->zone, $this->firstDay, $query->filter()),
            default => $view->month($window->calendar, $query->date, $this->time->zone, $query->filter()),
        };

        return new CalendarPage(
            $query,
            $query->with(date: $this->step($query, forward: false)),
            $query->with(date: $this->step($query, forward: true)),
            $query->with(date: $this->today()),
            $period,
            $window->calendar,
            // A window cut short would report gaps that are not there.
            $window->truncated ? [] : $this->review->issues($window->calendar, $from, $to),
            $window->revisions,
            $window->truncated,
            $this->calendar->countUnplaced(),
            $this->calendar->countOpenBatches(),
            $this->clock->now(),
            $this->time->zone->getName(),
            $this->firstDay,
        );
    }

    public function author(AuthorId $author): string
    {
        return $this->authors?->name($author) ?? $author->value;
    }

    /**
     * @return array<string, string>
     */
    public function authorChoices(): array
    {
        return $this->authors?->choices() ?? [];
    }

    /**
     * What the pages call a content: its title, else its reference; null when it does not exist yet.
     */
    public function content(ResourceReference $content): ?string
    {
        return IdeaContent::is($content) ? null : $this->contents?->title($content) ?? $content->toString();
    }

    /**
     * Where a content is edited, when it is an address a link may have. A browser drops the tabs and the ends of lines
     * of an address, which could turn a path into another site.
     */
    public function address(ResourceReference $content): ?string
    {
        $address = IdeaContent::is($content) ? null : $this->contents?->address($content);

        return null !== $address && 1 === preg_match('#^(?:https?://|/(?![/\\\\]))[^\x00-\x1F]*$#Di', $address) ? $address : null;
    }

    /**
     * The number of the last page of a list, from 1.
     */
    public function lastPage(int $total): int
    {
        return max(1, intdiv($total + $this->perPage - 1, $this->perPage));
    }

    /**
     * @return array{DateTimeImmutable, DateTimeImmutable}
     */
    private function bounds(CalendarQuery $query): array
    {
        $first = match ($query->view) {
            'day' => $query->date,
            'week' => $query->date->modify(\sprintf('-%d days', ((int) $query->date->format('N') - $this->firstDay + 7) % 7)),
            default => $query->date->modify('first day of this month'),
        };

        // Where the clocks skip midnight, a day starts at 1:00; the ones after it still start at midnight.
        return [$first->setTime(0, 0), $first->modify(match ($query->view) {
            'day' => '+1 day',
            'week' => '+7 days',
            default => '+1 month',
        })->setTime(0, 0)];
    }

    /**
     * The first day of the period before or after; a month is never skipped from its 31st.
     */
    private function step(CalendarQuery $query, bool $forward): DateTimeImmutable
    {
        [$from, $to] = $this->bounds($query);

        return $forward ? $to : $from->modify(match ($query->view) {
            'day' => '-1 day',
            'week' => '-7 days',
            default => '-1 month',
        })->setTime(0, 0);
    }
}
