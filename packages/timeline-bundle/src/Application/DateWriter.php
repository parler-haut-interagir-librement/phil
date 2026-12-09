<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Application;

use DateTimeImmutable;
use IntlCalendar;
use IntlDateFormatter;
use IntlDatePatternGenerator;
use IntlGregorianCalendar;
use LogicException;
use NumberFormatter;
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\Precision;
use Phil\TimelineBundle\Domain\Qualifier;

/**
 * Writes a date as a reader says it, in a locale: "c. 1820", "1820s", "19th century", "14 May 1820", "44 BCE".
 *
 * The months and the order of the parts come from ICU; the words around them from the texts of the bundle. A
 * century written `18XX` is said as the century most of its years belong to, "19th century", as people say it.
 */
final readonly class DateWriter
{
    public function __construct(private Texts $texts = new Texts())
    {
    }

    public function write(FuzzyDate $date, ?string $locale = null): string
    {
        $locale = $this->texts->locale($locale);
        $written = match ($date->precision) {
            Precision::Century => $this->texts->text('date.century', ['%ordinal%' => $this->ordinal(intdiv($date->year, 100) + 1, $locale)], $locale),
            Precision::Decade => $this->texts->text('date.decade', ['%year%' => $date->year], $locale),
            default => $this->calendar($date, $locale),
        };

        return match ($date->qualifier) {
            Qualifier::Exact => $written,
            Qualifier::Circa => $this->texts->text('date.circa', ['%date%' => $written], $locale),
            Qualifier::Before => $this->texts->text('date.before', ['%date%' => $written], $locale),
            Qualifier::After => $this->texts->text('date.after', ['%date%' => $written], $locale),
        };
    }

    /**
     * A span from a start to an end, or from a start with no end yet.
     */
    public function span(FuzzyDate $start, ?FuzzyDate $end, ?string $locale = null): string
    {
        $locale = $this->texts->locale($locale);

        if (!$end instanceof FuzzyDate) {
            return $this->texts->text('date.since', ['%start%' => $this->write($start, $locale)], $locale);
        }

        return $this->texts->text('date.span', ['%start%' => $this->write($start, $locale), '%end%' => $this->write($end, $locale)], $locale);
    }

    private function calendar(FuzzyDate $date, string $locale): string
    {
        $skeleton = match ($date->precision) {
            Precision::Month => 'yMMMM',
            Precision::Day => 'yMMMMd',
            Precision::Minute => 'yMMMMdjmm',
            default => 'y',
        };
        $moment = new DateTimeImmutable('@'.($date->firstMinute() * 60));
        // ICU switches to the Julian calendar before October 1582; the dates of the package stay Gregorian.
        $calendar = IntlCalendar::createInstance('UTC', $locale);

        if ($calendar instanceof IntlGregorianCalendar) {
            $calendar->setGregorianChange(-1.0E300);
        }

        $pattern = new IntlDatePatternGenerator($locale)->getBestPattern($skeleton);
        $written = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'UTC', $calendar, false === $pattern ? 'y' : $pattern)->format($moment);

        if (false === $written) {
            throw new LogicException(\sprintf('ICU could not write the date %s: %s', $date->toString(), intl_get_error_message()));
        }

        return $date->year >= 1 ? $written : $this->texts->text('date.bce', ['%date%' => $written], $locale);
    }

    private function ordinal(int $number, string $locale): string
    {
        $written = new NumberFormatter($locale, NumberFormatter::ORDINAL)->format($number);

        if (false === $written) {
            return (string) $number;
        }

        return $written;
    }
}
