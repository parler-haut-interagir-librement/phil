<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Application;

use Phil\BookingBundle\Application\AppointmentCalendar;
use Phil\BookingBundle\Tests\Fixture\World;
use Phil\Reservation\Interval;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AppointmentCalendar::class)]
final class AppointmentCalendarTest extends TestCase
{
    public function testAnAppointmentInUtc(): void
    {
        self::assertSame(implode("\r\n", [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//PHIL//phil/booking-bundle//EN',
            'CALSCALE:GREGORIAN',
            'BEGIN:VEVENT',
            'UID:phil-booking-r-1',
            'DTSTAMP:20270301T120000Z',
            'SEQUENCE:0',
            'DTSTART:20270303T150000Z',
            'DTEND:20270303T153000Z',
            'SUMMARY:Consultation',
            'URL:https://example.org/a',
            'STATUS:CONFIRMED',
            'END:VEVENT',
            'END:VCALENDAR',
            '',
        ]), $this->file('Consultation'));
    }

    public function testAChangeRaisesTheSequence(): void
    {
        $file = $this->file('Consultation', 3, true);

        self::assertStringContainsString("\r\nSEQUENCE:3\r\n", $file);
        self::assertStringContainsString("\r\nSTATUS:CANCELLED\r\n", $file);
        self::assertStringContainsString("\r\nSEQUENCE:0\r\n", $this->file('Consultation', -1));
    }

    public function testTheNameIsEscaped(): void
    {
        self::assertStringContainsString("\r\nSUMMARY:Yoga\\, danse\\; a\\\\b <i>&  END:VEVENT x\r\n", $this->file("Yoga, danse; a\\b <i>& \r\nEND:VEVENT\tx"));
    }

    /**
     * @return iterable<string, array{string, list<int>}>
     */
    public static function names(): iterable
    {
        // "SUMMARY:" takes 8 bytes of the 75.
        yield '75 bytes' => [str_repeat('a', 67), [75]];
        yield '76 bytes' => [str_repeat('a', 68), [75, 2]];
        yield 'three lines' => [str_repeat('a', 67 + 74 + 1), [75, 75, 2]];
        yield 'an accent across the limit' => [str_repeat('a', 66).'é', [74, 3]];
        yield 'an emoji across the limit' => [str_repeat('a', 64).'🎲', [72, 5]];
        yield 'an accent across the limit of the second line' => [str_repeat('a', 67 + 73).'é', [75, 74, 3]];
    }

    /**
     * @param list<int> $lengths
     */
    #[DataProvider('names')]
    public function testALineIsFoldedAt75Bytes(string $name, array $lengths): void
    {
        $lines = explode("\r\n", $this->file($name));
        $folded = \array_slice($lines, 10, \count($lengths));

        self::assertSame($lengths, array_map(strlen(...), $folded));
        self::assertSame('SUMMARY:'.$name, implode('', array_map(static fn (string $line, int $rank): string => 0 === $rank ? $line : substr($line, 1), $folded, array_keys($folded))));
        self::assertTrue(array_all($folded, static fn (string $line): bool => mb_check_encoding($line, 'UTF-8')));
        self::assertStringStartsWith('URL:', $lines[10 + \count($lengths)]);
    }

    public function testAnAppointmentIsNewAndBookedUnlessSaidOtherwise(): void
    {
        self::assertSame($this->file('Consultation'), AppointmentCalendar::file('r-1', new Interval(World::at('2027-03-03 10:00'), World::at('2027-03-03 10:30')), 'Consultation', 'https://example.org/a', World::at('2027-03-01 07:00')));
    }

    private function file(string $name, int $sequence = 0, bool $cancelled = false): string
    {
        return AppointmentCalendar::file('r-1', new Interval(World::at('2027-03-03 10:00'), World::at('2027-03-03 10:30')), $name, 'https://example.org/a', World::at('2027-03-01 07:00'), $sequence, $cancelled);
    }
}
