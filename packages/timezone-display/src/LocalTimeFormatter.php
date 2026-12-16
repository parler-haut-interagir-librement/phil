<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplay;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use IntlDateFormatter;

/**
 * Writes a time with ICU in the zone the server knows, and the attributes with which the browser rewrites it in its
 * own, after Basecamp's local_time.
 *
 * **The venue's time is the one that counts for an in-person event.** It is shown first, in the venue's zone; the
 * visitor's time follows only when its offset differs at that instant, "7:00 PM in Toronto, 1:00 AM for you". An
 * online event, or any other time, is shown in the visitor's zone alone.
 */
final readonly class LocalTimeFormatter
{
    /** The identifier under which Symfony UX registers the controller of `assets/src/local_time_controller.js`. */
    public const string CONTROLLER = 'phil--timezone-display--local-time';

    public function __construct(
        private FormatStyle $dateStyle = FormatStyle::Medium,
        private FormatStyle $timeStyle = FormatStyle::Short,
    ) {
    }

    /**
     * A time that belongs to no venue, such as the moment of a message, in the visitor's zone.
     */
    public function format(DateTimeInterface $instant, DateTimeZone $visitor, string $locale): DisplayedTime
    {
        return $this->formatEvent(new EventTime($instant, $visitor, Attendance::Online), $visitor, $locale);
    }

    /**
     * @param DateTimeZone $visitor the zone `DisplayTimeZone` resolved: the account's, the event's or the site's
     */
    public function formatEvent(EventTime $event, DateTimeZone $visitor, string $locale): DisplayedTime
    {
        $inPerson = Attendance::InPerson === $event->attendance;
        $shownZone = $inPerson ? $event->zone : $visitor;
        $differs = $visitor->getOffset($event->instant) !== $shownZone->getOffset($event->instant);
        $datetime = $event->instant->format('Y-m-d\TH:i:s\Z');

        return new DisplayedTime(
            $datetime,
            $this->write($event->instant, $shownZone, $locale),
            $inPerson && $differs ? $this->write($event->instant, $visitor, $locale) : null,
            [
                'datetime' => $datetime,
                'data-controller' => self::CONTROLLER,
                'data-'.self::CONTROLLER.'-zone-value' => $shownZone->getName(),
                'data-'.self::CONTROLLER.'-attendance-value' => $event->attendance->value,
                // Intl.DateTimeFormat reads BCP 47 tags: fr-CA, not ICU's fr_CA, and no @keywords.
                'data-'.self::CONTROLLER.'-locale-value' => strtr(explode('@', $locale)[0], '_', '-'),
                'data-'.self::CONTROLLER.'-date-style-value' => $this->dateStyle->value,
                'data-'.self::CONTROLLER.'-time-style-value' => $this->timeStyle->value,
            ],
        );
    }

    private function write(DateTimeImmutable $instant, DateTimeZone $zone, string $locale): FormattedTime
    {
        $name = $zone->getName();
        $text = new IntlDateFormatter($locale, $this->dateStyle->icu(), $this->timeStyle->icu(), $zone);
        $abbreviation = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, $zone, null, 'z');
        // ICU names a zone without a city "Unknown Location" in the locale's words.
        $hasCity = str_contains($name, '/') && !str_starts_with($name, 'Etc/');
        $city = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, $zone, null, 'VVV');

        return new FormattedTime(
            $this->text($text, $instant),
            $name,
            $this->text($abbreviation, $instant),
            $hasCity ? $this->text($city, $instant) : null,
        );
    }

    private function text(IntlDateFormatter $formatter, DateTimeImmutable $instant): string
    {
        return (string) $formatter->format($instant);
    }
}
