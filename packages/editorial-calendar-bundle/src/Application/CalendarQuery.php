<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Application;

use DateTimeImmutable;
use Phil\EditorialCalendar\AuthorId;
use Phil\EditorialCalendar\Filter;
use Phil\EditorialCalendar\ItemState;

/**
 * What the calendar page shows: a day, a week or a month, and which items.
 */
final readonly class CalendarQuery
{
    public const array VIEWS = ['month', 'week', 'day'];

    /**
     * @param 'day'|'month'|'week' $view
     * @param DateTimeImmutable    $date the local midnight of a day of the period
     */
    public function __construct(
        public string $view,
        public DateTimeImmutable $date,
        public ?AuthorId $author = null,
        public ?string $section = null,
        public ?ItemState $state = null,
    ) {
    }

    public function filter(): Filter
    {
        $filter = Filter::all();

        if ($this->author instanceof AuthorId) {
            $filter = $filter->byAuthors($this->author);
        }

        if (null !== $this->section) {
            $filter = $filter->bySections($this->section);
        }

        return $this->state instanceof ItemState ? $filter->byStates($this->state) : $filter;
    }

    /**
     * The same query in another view, or on another day.
     *
     * @param 'day'|'month'|'week'|null $view
     */
    public function with(?string $view = null, ?DateTimeImmutable $date = null): self
    {
        return new self($view ?? $this->view, $date ?? $this->date, $this->author, $this->section, $this->state);
    }

    /**
     * The parameters of the address of the page.
     *
     * @return array<string, string>
     */
    public function parameters(): array
    {
        return array_filter([
            'view' => $this->view,
            'date' => $this->date->format('Y-m-d'),
            'author' => $this->author?->value,
            'section' => $this->section,
            'state' => $this->state?->value,
        ], static fn (?string $value): bool => null !== $value);
    }
}
