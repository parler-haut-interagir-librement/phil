<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Tests\Unit;

use Phil\NaturalDates\ConfirmedDate;
use Phil\NaturalDates\DateReader;
use Phil\NaturalDates\Exception\ImpreciseDate;
use Phil\NaturalDates\Exception\InvalidStoredDate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfirmedDate::class)]
#[CoversClass(InvalidStoredDate::class)]
final class ConfirmedDateTest extends TestCase
{
    public function testItIsStoredAsAnArray(): void
    {
        $confirmed = $this->confirm('jeudi prochain 19 h');

        self::assertSame([
            'text' => 'jeudi prochain 19 h',
            'start' => '2026-11-19T19:00:00-05:00',
            'end' => '2026-11-19T19:01:00-05:00',
            'timezone' => 'America/Toronto',
            'precision' => 'minute',
            'interval' => false,
        ], $confirmed->toArray());
        self::assertTrue($confirmed->isMoment());
        self::assertSame('2026-11-19 19:00', $confirmed->moment()->format('Y-m-d H:i'));
    }

    public function testItReadsBackAsItWasStored(): void
    {
        foreach (['samedi de 13 h à 17 h', 'au printemps', 'jeudi prochain 19 h', '14 mars 2027 à 3 h'] as $text) {
            $confirmed = $this->confirm($text);
            $read = ConfirmedDate::fromArray($confirmed->toArray());

            self::assertEquals($confirmed, $read);
            self::assertSame('America/Toronto', $read->start->getTimezone()->getName());
            self::assertSame('America/Toronto', $read->end->getTimezone()->getName());
        }

        self::assertSame(str_repeat('é', 200), ConfirmedDate::fromArray(['text' => str_repeat('é', 200)] + $this->stored())->text);
    }

    public function testAPeriodIsNoMoment(): void
    {
        $confirmed = $this->confirm('samedi de 13 h à 17 h');

        self::assertFalse($confirmed->isMoment());
        self::assertFalse($this->confirm('demain')->isMoment());
        $this->expectExceptionObject(new ImpreciseDate('"samedi de 13 h à 17 h" names a period, not a moment.'));

        $confirmed->moment();
    }

    /**
     * @return iterable<string, array{array<mixed>, string, string}>
     */
    public static function invalid(): iterable
    {
        yield 'an unknown key' => [['extra' => 1], 'extra', 'unknown key'];
        yield 'a numbered key' => [[0 => 1], '0', 'unknown key'];
        yield 'no text' => [['text' => null], 'text', 'not a string'];
        yield 'a text not a string' => [['text' => 7], 'text', 'not a string'];
        yield 'an empty text' => [['text' => ''], 'text', 'not 1 to 200 characters of UTF-8'];
        yield 'a blank text' => [['text' => '  '], 'text', 'not 1 to 200 characters of UTF-8'];
        yield 'a long text' => [['text' => str_repeat('a', 201)], 'text', 'not 1 to 200 characters of UTF-8'];
        yield 'a text not UTF-8' => [['text' => "\xff"], 'text', 'not 1 to 200 characters of UTF-8'];
        yield 'no timezone' => [['timezone' => null], 'timezone', 'not a string'];
        yield 'an unknown timezone' => [['timezone' => 'Mars/Olympus'], 'timezone', 'not a timezone'];
        yield 'a start without its offset' => [['start' => '2026-11-19 19:00'], 'start', 'not a date and time of ISO 8601 with its offset'];
        yield 'a start in UTC as Z' => [['start' => '2026-11-19T19:00:00Z'], 'start', 'not a date and time of ISO 8601 with its offset'];
        yield 'a start that overflows' => [['start' => '2026-13-01T00:00:00-05:00'], 'start', 'not a date and time of ISO 8601 with its offset'];
        yield 'a start at another offset' => [['start' => '2026-11-19T19:00:00+00:00'], 'start', 'not at the offset of the timezone'];
        yield 'an end not a string' => [['end' => 5], 'end', 'not a string'];
        yield 'an end at the start' => [['end' => '2026-11-19T19:00:00-05:00'], 'end', 'not after the start'];
        yield 'an end before the start' => [['end' => '2026-11-19T18:59:00-05:00'], 'end', 'not after the start'];
        yield 'an unknown precision' => [['precision' => 'hour'], 'precision', 'not a precision'];
        yield 'no interval' => [['interval' => null], 'interval', 'not a boolean'];
        yield 'an interval not a boolean' => [['interval' => 1], 'interval', 'not a boolean'];
    }

    /**
     * @param array<mixed> $changes
     */
    #[DataProvider('invalid')]
    public function testAStoredDateThatBreaksARuleIsRefusedWithItsKey(array $changes, string $key, string $reason): void
    {
        $this->expectExceptionObject(new InvalidStoredDate($key, $reason));

        ConfirmedDate::fromArray(array_filter($changes + $this->stored(), static fn (mixed $value): bool => null !== $value));
    }

    public function testTheRefusalNamesTheKeyAndTheRule(): void
    {
        $refusal = new InvalidStoredDate('end', 'not after the start');

        self::assertSame('The stored date is invalid at "end": not after the start.', $refusal->getMessage());
        self::assertSame(['end', 'not after the start'], [$refusal->key, $refusal->reason]);
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        return $this->confirm('jeudi prochain 19 h')->toArray();
    }

    private function confirm(string $text): ConfirmedDate
    {
        $reading = new DateReader()->read($text, Context::of());

        return $reading->confirm($reading->fingerprint());
    }
}
