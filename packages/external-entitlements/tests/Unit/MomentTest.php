<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Tests\Unit;

use DateTimeImmutable;
use Phil\ExternalEntitlements\Internal\Moment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Moment::class)]
final class MomentTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function months(): iterable
    {
        yield 'a month' => ['2026-12-01T08:30:15+00:00', 1, '2027-01-01T08:30:15+00:00'];
        yield 'the 31st into February' => ['2027-01-31T08:00:00+00:00', 1, '2027-02-28T08:00:00+00:00'];
        yield 'the 31st into a leap February' => ['2028-01-31T08:00:00+00:00', 1, '2028-02-29T08:00:00+00:00'];
        yield 'the 30th into March' => ['2027-01-30T08:00:00+00:00', 2, '2027-03-30T08:00:00+00:00'];
        yield 'the 31st into April' => ['2026-12-31T23:00:00+00:00', 4, '2027-04-30T23:00:00+00:00'];
        yield 'a year from a leap day' => ['2028-02-29T00:00:00+00:00', 12, '2029-02-28T00:00:00+00:00'];
    }

    #[DataProvider('months')]
    public function testMonthsKeepTheDayOrTakeTheLastOne(string $from, int $months, string $expected): void
    {
        self::assertSame($expected, Moment::addMonths(new DateTimeImmutable($from), $months)->format(\DATE_ATOM));
    }

    public function testAMomentIsReadInUtcWithItsFraction(): void
    {
        self::assertSame('2026-12-01T13:00:00.123000+00:00', Moment::parse('2026-12-01T08:00:00.123-05:00', 'p')->format('Y-m-d\TH:i:s.uP'));
        self::assertSame('2026-12-01T08:00:00+00:00', Moment::parse('2026-12-01T08:00:00Z', 'p')->format(\DATE_ATOM));
        self::assertSame('2026-12-01T08:00:00+00:00', Moment::parse('2026-12-01T08:00:00.123456Z', 'p')->format(\DATE_ATOM));
    }
}
