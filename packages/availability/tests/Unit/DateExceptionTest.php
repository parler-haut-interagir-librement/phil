<?php

declare(strict_types=1);

namespace Phil\Availability\Tests\Unit;

use Phil\Availability\DateException;
use Phil\Availability\Exception\InvalidDateException;
use Phil\Availability\Exception\InvalidDay;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DateException::class)]
#[CoversClass(InvalidDateException::class)]
final class DateExceptionTest extends TestCase
{
    public function testADayIsClosedWithoutHours(): void
    {
        self::assertTrue(DateException::closed('2027-12-24')->isClosed());
        self::assertSame('2027-12-24', DateException::closed('2027-12-24')->day);
        self::assertFalse(new DateException('2027-12-24', [[540, 720]])->isClosed());
    }

    /**
     * @param list<array{int, int}> $hours
     * @param list<array{int, int}> $expected
     */
    #[DataProvider('hours')]
    public function testHoursAreKeptInOrder(array $hours, array $expected): void
    {
        self::assertSame($expected, new DateException('2027-12-24', $hours)->hours);
    }

    /**
     * @return iterable<string, array{list<array{int, int}>, list<array{int, int}>}>
     */
    public static function hours(): iterable
    {
        yield 'the first minute' => [[[0, 1]], [[0, 1]]];
        yield 'the last minute' => [[[1439, 1440]], [[1439, 1440]]];
        yield 'two days whole' => [[[0, 2880]], [[0, 2880]]];
        yield 'out of order' => [[[780, 1020], [540, 720]], [[540, 720], [780, 1020]]];
        yield 'ranges that touch' => [[[540, 720], [720, 780]], [[540, 720], [720, 780]]];
    }

    /**
     * @param list<array{int, int}> $hours
     */
    #[DataProvider('notHours')]
    public function testHoursThatCannotBeAreRefused(array $hours, string $message): void
    {
        $this->expectException(InvalidDateException::class);
        $this->expectExceptionMessageIsOrContains($message);

        new DateException('2027-12-24', $hours);
    }

    /**
     * @return iterable<string, array{list<array{int, int}>, string}>
     */
    public static function notHours(): iterable
    {
        yield 'before the day' => [[[-1, 60]], 'not -1 to 60'];
        yield 'a start on the next day' => [[[1440, 1500]], 'not 1440 to 1500'];
        yield 'no length' => [[[600, 600]], 'not 600 to 600'];
        yield 'backwards' => [[[600, 540]], 'not 600 to 540'];
        yield 'after the next day' => [[[600, 2881]], 'not 600 to 2881'];
        yield 'an overlap of a minute' => [[[540, 720], [719, 780]], 'of 2027-12-24 do not overlap'];
    }

    public function testWhatIsNotADayIsRefused(): void
    {
        $this->expectException(InvalidDay::class);

        DateException::closed('2027-02-29');
    }
}
