<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Tests\Unit\Announcement;

use Phil\DigitalSignage\Announcement\Announcement;
use Phil\DigitalSignage\Announcement\AnnouncementBoard;
use Phil\DigitalSignage\Announcement\Priority;
use Phil\DigitalSignage\Exception\InvalidSignage;
use Phil\DigitalSignage\Tests\Support\Make;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Announcement::class)]
#[CoversClass(AnnouncementBoard::class)]
#[CoversClass(Priority::class)]
final class AnnouncementTest extends TestCase
{
    public function testAnAnnouncementKeepsItsTextOnOneLine(): void
    {
        $announcement = new Announcement('a', "  Lunch\nis served ");

        self::assertSame('Lunch is served', $announcement->text);
        self::assertSame(['id' => 'a', 'text' => 'Lunch is served', 'priority' => 'normal'], $announcement->toArray());
        self::assertSame(280, mb_strlen(new Announcement('a', str_repeat('é', 280))->text));
    }

    /**
     * @return iterable<string, array{callable(): Announcement, string}>
     */
    public static function invalidAnnouncements(): iterable
    {
        $text = 'An announcement has an identifier and a text of 280 characters at most.';

        yield 'no identifier' => [static fn (): Announcement => new Announcement('', 'Hi'), $text];
        yield 'no text' => [static fn (): Announcement => new Announcement('a', ' '), $text];
        yield 'a long text' => [static fn (): Announcement => new Announcement('a', str_repeat('a', 281)), $text];
        yield 'not UTF-8' => [static fn (): Announcement => new Announcement('a', "\xFF"), $text];
        yield 'an end at its start' => [static fn (): Announcement => new Announcement('a', 'Hi', Priority::Normal, Make::at('10:00'), Make::at('10:00')), 'An announcement ends after it starts.'];
        yield 'a screen that cannot be one' => [static fn (): Announcement => new Announcement('a', 'Hi', screens: ['Hall']), 'A screen identifier has 1 to 64 lowercase letters, digits and dashes, such as hall.'];
    }

    /**
     * @param callable(): Announcement $announcement
     */
    #[DataProvider('invalidAnnouncements')]
    public function testAnInvalidAnnouncementIsRefused(callable $announcement, string $reason): void
    {
        $this->expectExceptionObject(InvalidSignage::because($reason));

        $announcement();
    }

    public function testAnAnnouncementIsShownOnItsScreensBetweenItsStartAndItsEnd(): void
    {
        $everywhere = new Announcement('a', 'Hi');
        $timed = new Announcement('b', 'Hi', Priority::Normal, Make::at('10:00'), Make::at('11:00'), ['hall', 'door']);
        $open = new Announcement('c', 'Hi', Priority::Normal, null, Make::at('11:00'));

        self::assertTrue($everywhere->isShownAt('desk', Make::at('00:00')));
        self::assertFalse($timed->isShownAt('hall', Make::at('09:59')));
        self::assertTrue($timed->isShownAt('hall', Make::at('10:00')));
        self::assertTrue($timed->isShownAt('door', Make::at('10:59')));
        self::assertFalse($timed->isShownAt('hall', Make::at('11:00')));
        self::assertFalse($timed->isShownAt('desk', Make::at('10:30')));
        self::assertTrue($open->isShownAt('desk', Make::at('10:59')));
        self::assertFalse($open->isShownAt('desk', Make::at('11:00')));
        self::assertTrue(new Announcement('d', 'Hi', Priority::Normal, Make::at('10:00'))->isShownAt('desk', Make::at('23:00')));
    }

    public function testTheBoardShowsTheUrgentFirstThenTheMostRecent(): void
    {
        $announcements = [
            new Announcement('old', 'Old', Priority::Normal, Make::at('08:00')),
            new Announcement('always', 'Always'),
            new Announcement('new', 'New', Priority::Normal, Make::at('09:00')),
            new Announcement('fire', 'Fire', Priority::Urgent, Make::at('07:00')),
            new Announcement('b', 'Same', Priority::Normal, Make::at('09:00')),
            new Announcement('elsewhere', 'Elsewhere', Priority::Urgent, null, null, ['door']),
            new Announcement('later', 'Later', Priority::Urgent, Make::at('11:00')),
        ];

        $shown = AnnouncementBoard::shownAt($announcements, 'hall', Make::at('10:00'));

        self::assertSame(['fire', 'b', 'new', 'old', 'always'], array_map(static fn (Announcement $announcement): string => $announcement->id, $shown));
    }

    public function testTheNextChangeIsAStartOrAnEndOfAnAnnouncementOfTheScreen(): void
    {
        $announcements = [
            new Announcement('a', 'A', Priority::Normal, Make::at('10:00'), Make::at('12:00')),
            new Announcement('b', 'B', Priority::Normal, Make::at('09:00'), Make::at('09:30'), ['door']),
            new Announcement('c', 'C', Priority::Normal, null, Make::at('11:00'), ['hall']),
            new Announcement('d', 'D'),
        ];

        self::assertEquals(Make::at('10:00'), AnnouncementBoard::nextChangeAfter($announcements, 'hall', Make::at('08:00')));
        self::assertEquals(Make::at('09:00'), AnnouncementBoard::nextChangeAfter($announcements, 'door', Make::at('08:00')));
        self::assertEquals(Make::at('11:00'), AnnouncementBoard::nextChangeAfter($announcements, 'hall', Make::at('10:00')));
        self::assertEquals(Make::at('10:00'), AnnouncementBoard::nextChangeAfter($announcements, 'door', Make::at('09:30')));
        self::assertEquals(Make::at('12:00'), AnnouncementBoard::nextChangeAfter($announcements, 'door', Make::at('10:00')));
        self::assertNull(AnnouncementBoard::nextChangeAfter($announcements, 'hall', Make::at('12:00')));
    }
}
