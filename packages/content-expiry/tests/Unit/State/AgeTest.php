<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\State;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ContentExpiry\State\Age;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Age::class)]
final class AgeTest extends TestCase
{
    #[TestWith(['2027-03-01 12:00:00', '2027-03-01 12:00:00', 'day', 0])]
    #[TestWith(['2027-03-01 12:00:01', '2027-03-01 12:00:00', 'day', 0])]
    #[TestWith(['2029-03-01 12:00:00', '2027-03-01 12:00:00', 'day', 0])]
    #[TestWith(['2027-02-28 12:00:01', '2027-03-01 12:00:00', 'day', 0])]
    #[TestWith(['2027-02-28 12:00:00', '2027-03-01 12:00:00', 'day', 1])]
    #[TestWith(['2027-02-01 12:00:00', '2027-03-01 12:00:00', 'month', 1])]
    #[TestWith(['2026-03-02 12:00:00', '2027-03-01 12:00:00', 'month', 11])]
    #[TestWith(['2026-03-01 12:00:00', '2027-03-01 12:00:00', 'year', 1])]
    #[TestWith(['2024-02-29 12:00:00', '2027-02-28 12:00:00', 'year', 2])]
    public function testAnAgeIsInItsLargestUnit(string $from, string $to, string $unit, int $count): void
    {
        $age = Age::between(World::at($from), World::at($to));

        self::assertSame([$unit, $count, 'age.'.$unit], [$age->unit, $age->count, $age->translationKey()]);
    }

    /**
     * On 1 March at 01:00 in Paris, it is still February in UTC.
     */
    public function testAnAgeIsCountedInUtc(): void
    {
        $paris = new DateTimeZone('Europe/Paris');
        $age = Age::between(new DateTimeImmutable('2027-01-31 23:30', new DateTimeZone('UTC')), new DateTimeImmutable('2027-03-01 00:15', $paris));

        self::assertSame(['day', 27], [$age->unit, $age->count]);
        $age = Age::between(new DateTimeImmutable('2027-02-01 00:15', $paris), new DateTimeImmutable('2027-02-28 23:30', new DateTimeZone('UTC')));
        self::assertSame(['day', 28], [$age->unit, $age->count]);
    }
}
