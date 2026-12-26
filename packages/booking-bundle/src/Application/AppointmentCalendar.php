<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Application;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Reservation\Interval;

/**
 * One appointment as an iCalendar file (RFC 5545): its times in UTC, its identifier the reservation's, so that a
 * calendar that reads the file again after a move or a cancellation changes the entry it has. Lines longer than 75
 * octets are folded, never inside a character.
 */
final class AppointmentCalendar
{
    public const string MEDIA_TYPE = 'text/calendar';

    /**
     * @param int $sequence raised by each change, from 0
     */
    public static function file(string $reservationId, Interval $interval, string $summary, string $url, DateTimeImmutable $stamp, int $sequence = 0, bool $cancelled = false): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//PHIL//phil/booking-bundle//EN',
            'CALSCALE:GREGORIAN',
            'BEGIN:VEVENT',
            'UID:phil-booking-'.$reservationId,
            'DTSTAMP:'.self::utc($stamp),
            'SEQUENCE:'.max(0, $sequence),
            'DTSTART:'.self::utc($interval->start),
            'DTEND:'.self::utc($interval->end),
            'SUMMARY:'.self::text($summary),
            'URL:'.$url,
            'STATUS:'.($cancelled ? 'CANCELLED' : 'CONFIRMED'),
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode('', array_map(self::fold(...), $lines));
    }

    private static function utc(DateTimeImmutable $moment): string
    {
        return $moment->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
    }

    private static function text(string $value): string
    {
        $value = (string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value);

        return str_replace(['\\', ',', ';'], ['\\\\', '\,', '\;'], $value);
    }

    private static function fold(string $line): string
    {
        $folded = mb_strcut($line, 0, 75);

        for ($rest = substr($line, \strlen($folded)); '' !== $rest; $rest = substr($rest, \strlen($part))) {
            $part = mb_strcut($rest, 0, 74);
            $folded .= "\r\n ".$part;
        }

        return $folded."\r\n";
    }
}
