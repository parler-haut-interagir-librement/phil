<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplay\Tests\Unit;

use Phil\TimezoneDisplay\ReportedTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportedTimeZone::class)]
final class ReportedTimeZoneTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function zones(): iterable
    {
        yield 'a canonical name' => ['America/Toronto'];
        yield 'a name kept for compatibility' => ['Asia/Calcutta'];
        yield 'a link to another zone' => ['US/Eastern'];
        yield 'UTC' => ['UTC'];
        yield 'an Etc zone' => ['Etc/GMT+5'];
    }

    #[DataProvider('zones')]
    public function testAZoneOfTheDatabaseIsReadUnderItsName(string $reported): void
    {
        self::assertSame($reported, ReportedTimeZone::parse($reported)?->getName());
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function notZones(): iterable
    {
        yield 'nothing' => [null];
        yield 'an empty name' => [''];
        yield 'an offset' => ['+05:00'];
        yield 'an abbreviation' => ['PST'];
        yield 'another case' => ['america/toronto'];
        yield 'a space around it' => [' America/Toronto'];
        yield 'a made-up city' => ['America/Atlantis'];
        yield 'a path' => ['../America/Toronto'];
    }

    #[DataProvider('notZones')]
    public function testAnythingElseIsRefused(?string $reported): void
    {
        self::assertNull(ReportedTimeZone::parse($reported));
    }
}
