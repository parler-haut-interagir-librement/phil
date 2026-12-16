<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Language;

use DateTimeImmutable;
use Phil\NaturalDates\Internal\Calendar;
use Phil\NaturalDates\Internal\Layout;
use Phil\NaturalDates\Language;
use Phil\NaturalDates\Reading;
use Phil\NaturalDates\Season;
use Phil\NaturalDates\Unit;
use Phil\NaturalDates\Word;

/**
 * English: "next Thursday at 7 pm", "this weekend", "mid-March", "two weeks ago".
 */
final class English implements Language
{
    private const array WEEKDAYS = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    private const array MONTHS = [1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August',
        'September', 'October', 'November', 'December'];

    public function code(): string
    {
        return 'en';
    }

    public function words(): array
    {
        $words = [];

        foreach (self::WEEKDAYS as $day => $name) {
            $words[$name] = Word::weekday($day);
        }

        foreach (['mon' => 1, 'tue' => 2, 'tues' => 2, 'wed' => 3, 'thu' => 4, 'thur' => 4, 'thurs' => 4, 'fri' => 5,
            'sat' => 6, 'sun' => 7] as $short => $day) {
            $words[$short] = Word::weekday($day);
        }

        foreach (self::MONTHS as $month => $name) {
            $words[$name] = Word::month($month);
        }

        foreach (['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9,
            'sept' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12] as $short => $month) {
            $words[$short] = Word::month($month);
        }

        foreach (['a' => 1, 'an' => 1, 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6,
            'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10, 'eleven' => 11, 'twelve' => 12, 'fifteen' => 15,
            'twenty' => 20, 'thirty' => 30] as $name => $number) {
            $words[$name] = Word::number($number);
        }

        foreach (['minute' => Unit::Minute, 'minutes' => Unit::Minute, 'hour' => Unit::Hour, 'hours' => Unit::Hour,
            "o'clock" => Unit::Hour, 'day' => Unit::Day, 'days' => Unit::Day, 'week' => Unit::Week, 'weeks' => Unit::Week,
            'weekend' => Unit::Weekend, 'week-end' => Unit::Weekend, 'month' => Unit::Month, 'months' => Unit::Month,
            'year' => Unit::Year, 'years' => Unit::Year] as $name => $unit) {
            $words[$name] = Word::unit($unit);
        }

        foreach (Season::cases() as $season) {
            $words[$season->value] = Word::season($season);
        }

        return $words + [
            'first' => Word::ordinal(1),
            'today' => Word::dayOffset(0),
            'tomorrow' => Word::dayOffset(1),
            'day after tomorrow' => Word::dayOffset(2),
            'yesterday' => Word::dayOffset(-1),
            'day before yesterday' => Word::dayOffset(-2),
            'now' => Word::now(),
            'next' => Word::next(),
            'last' => Word::last(),
            'this' => Word::this(),
            'in' => Word::in(),
            'ago' => Word::ago(),
            'morning' => Word::partOfDay(6, 12),
            'afternoon' => Word::partOfDay(12, 17),
            'evening' => Word::partOfDay(17, 24),
            'tonight' => Word::partOfDay(17, 24),
            'noon' => Word::time(12),
            'midday' => Word::time(12),
            'midnight' => Word::time(0),
            'fall' => Word::season(Season::Autumn),
            'early' => Word::early(),
            'beginning of' => Word::early(),
            'mid' => Word::mid(),
            'middle of' => Word::mid(),
            'late' => Word::late(),
            'end of' => Word::late(),
            'week of' => Word::weekOf(),
            'from' => Word::opener(),
            'between' => Word::opener(),
            'to' => Word::closer(separatesAlone: true),
            'until' => Word::closer(separatesAlone: true),
            'till' => Word::closer(separatesAlone: true),
            'through' => Word::closer(separatesAlone: true),
            'and' => Word::closer(),
            'at' => Word::at(),
            'around' => Word::at(),
            'the' => Word::filler(),
            'on' => Word::filler(),
            'of' => Word::filler(),
        ];
    }

    public function describe(Reading $reading): string
    {
        $layout = Layout::of($reading);
        $from = $layout->from;
        $to = $layout->to;

        return match ($layout->shape) {
            Layout::MOMENT => \sprintf('%s, %s', $this->day($from, $layout->showsYear), $this->time($from)),
            Layout::DAY => $this->day($from, $layout->showsYear),
            Layout::DAY_PART => \sprintf('%s, from %s to %s', $this->day($from, $layout->showsYear), $this->time($from), $this->time($to)),
            Layout::DAYS => $this->days($from, $to, $layout->showsYear),
            Layout::MOMENTS => \sprintf('from %s, %s to %s, %s', $this->day($from, $layout->showsYear), $this->time($from), $this->day(Layout::isMidnight($to) ? Calendar::addDays($to, -1) : $to, $layout->showsYear), $this->time($to)),
            Layout::WEEK => 'the week of '.$this->day($from, $layout->showsYear),
            Layout::MONTH => \sprintf('%s %s', self::MONTHS[Calendar::month($from)], $from->format('Y')),
            Layout::SEASON => \sprintf('%s %s', $layout->season->value, Season::Winter === $layout->season ? \sprintf('%s–%d', $from->format('Y'), Calendar::year($from) + 1) : $from->format('Y')),
            default => $from->format('Y'),
        };
    }

    public function question(Reading $reading): string
    {
        return ucfirst($this->describe($reading)).'?';
    }

    private function day(DateTimeImmutable $day, bool $withYear): string
    {
        return \sprintf('%s, %s %s', self::WEEKDAYS[Calendar::weekday($day)], self::MONTHS[Calendar::month($day)], $day->format('j'))
            .($withYear ? ', '.$day->format('Y') : '');
    }

    private function days(DateTimeImmutable $first, DateTimeImmutable $last, bool $withYear): string
    {
        $firstMonth = self::MONTHS[Calendar::month($first)];
        $lastMonth = self::MONTHS[Calendar::month($last)];

        if ($first->format('Y') !== $last->format('Y')) {
            return \sprintf('%s %s, %s to %s %s, %s', $firstMonth, $first->format('j'), $first->format('Y'), $lastMonth, $last->format('j'), $last->format('Y'));
        }

        $year = $withYear ? ', '.$first->format('Y') : '';

        return $first->format('n') === $last->format('n')
            ? \sprintf('%s %s to %s%s', $firstMonth, $first->format('j'), $last->format('j'), $year)
            : \sprintf('%s %s to %s %s%s', $firstMonth, $first->format('j'), $lastMonth, $last->format('j'), $year);
    }

    private function time(DateTimeImmutable $moment): string
    {
        return Layout::isMidnight($moment) ? 'midnight' : $moment->format('g:i A');
    }
}
