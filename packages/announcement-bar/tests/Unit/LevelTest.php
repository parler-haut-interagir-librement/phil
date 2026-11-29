<?php

declare(strict_types=1);

namespace Phil\AnnouncementBar\Tests\Unit;

use Phil\AnnouncementBar\Level;
use Phil\AnnouncementBar\Visitors;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Level::class)]
#[CoversClass(Visitors::class)]
final class LevelTest extends TestCase
{
    public function testOnlyAnUrgentAnnouncementIsAnAlert(): void
    {
        self::assertSame('alert', Level::Urgent->role());
        self::assertSame('region', Level::Warning->role());
        self::assertSame('region', Level::Info->role());
    }

    /**
     * @return iterable<string, array{Level, Level, bool}>
     */
    public static function providePrecedence(): iterable
    {
        yield 'urgent, urgent' => [Level::Urgent, Level::Urgent, false];
        yield 'urgent, warning' => [Level::Urgent, Level::Warning, true];
        yield 'urgent, info' => [Level::Urgent, Level::Info, true];
        yield 'warning, urgent' => [Level::Warning, Level::Urgent, false];
        yield 'warning, warning' => [Level::Warning, Level::Warning, false];
        yield 'warning, info' => [Level::Warning, Level::Info, true];
        yield 'info, urgent' => [Level::Info, Level::Urgent, false];
        yield 'info, warning' => [Level::Info, Level::Warning, false];
        yield 'info, info' => [Level::Info, Level::Info, false];
    }

    #[DataProvider('providePrecedence')]
    public function testPrecedes(Level $level, Level $other, bool $expected): void
    {
        self::assertSame($expected, $level->precedes($other));
    }

    public function testTheVisitorsAnAudienceTakes(): void
    {
        self::assertTrue(Visitors::Everyone->accepts(true));
        self::assertTrue(Visitors::Everyone->accepts(false));
        self::assertTrue(Visitors::SignedIn->accepts(true));
        self::assertFalse(Visitors::SignedIn->accepts(false));
        self::assertFalse(Visitors::Guests->accepts(true));
        self::assertTrue(Visitors::Guests->accepts(false));
    }
}
