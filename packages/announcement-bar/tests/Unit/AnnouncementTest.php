<?php

declare(strict_types=1);

namespace Phil\AnnouncementBar\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\AnnouncementBar\Announcement;
use Phil\AnnouncementBar\AnnouncementLink;
use Phil\AnnouncementBar\Audience;
use Phil\AnnouncementBar\Dismissals;
use Phil\AnnouncementBar\Exception\InvalidAnnouncement;
use Phil\AnnouncementBar\Level;
use Phil\AnnouncementBar\Visitor;
use Phil\AnnouncementBar\Visitors;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Announcement::class)]
final class AnnouncementTest extends TestCase
{
    public function testTheDefaults(): void
    {
        $announcement = new Announcement('doors', ' Doors open at 9 ');

        self::assertSame('doors', $announcement->id);
        self::assertSame('Doors open at 9', $announcement->message);
        self::assertSame(Level::Info, $announcement->level);
        self::assertNull($announcement->link);
        self::assertNull($announcement->startsAt);
        self::assertNull($announcement->endsAt);
        self::assertEquals(new Audience(), $announcement->audience);
        self::assertTrue($announcement->dismissible);
        self::assertTrue($announcement->isLiveAt(new DateTimeImmutable('@0')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideIdentifiers(): iterable
    {
        yield 'one character' => ['a'];
        yield 'a digit' => ['7'];
        yield 'inner hyphens' => ['spring-sale-2027'];
        yield 'the longest' => [str_repeat('a', 64)];
    }

    #[DataProvider('provideIdentifiers')]
    public function testIdentifiers(string $id): void
    {
        self::assertSame($id, new Announcement($id, 'Hello')->id);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRefusedIdentifiers(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Sale'];
        yield 'a leading hyphen' => ['-sale'];
        yield 'a trailing hyphen' => ['sale-'];
        yield 'a dot' => ['sale.2027'];
        yield 'the separator' => ['a~b'];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'a line after' => ["sale\n"];
    }

    #[DataProvider('provideRefusedIdentifiers')]
    public function testRefusedIdentifiers(string $id): void
    {
        $this->expectExceptionObject(InvalidAnnouncement::because(\sprintf('The identifier "%s" is 1 to 64 lowercase letters, digits and inner hyphens.', mb_substr($id, 0, 70))));

        new Announcement($id, 'Hello');
    }

    public function testAMultibyteIdentifierIsCutInCharactersInTheMessage(): void
    {
        $this->expectExceptionObject(InvalidAnnouncement::because(\sprintf('The identifier "%s" is 1 to 64 lowercase letters, digits and inner hyphens.', str_repeat('é', 70))));

        new Announcement(str_repeat('é', 100), 'Hello');
    }

    public function testALongIdentifierIsCutInTheMessage(): void
    {
        $this->expectExceptionObject(InvalidAnnouncement::because(\sprintf('The identifier "%s" is 1 to 64 lowercase letters, digits and inner hyphens.', str_repeat('A', 70))));

        new Announcement(str_repeat('A', 100), 'Hello');
    }

    public function testTheMessageIsChecked(): void
    {
        self::assertSame(str_repeat('é', 280), new Announcement('a', str_repeat('é', 280))->message);

        $this->expectExceptionObject(InvalidAnnouncement::because('The message is UTF-8 text of 1 to 280 characters.'));

        new Announcement('a', str_repeat('é', 281));
    }

    public function testThePeriod(): void
    {
        $announcement = new Announcement('sale', 'Sale', startsAt: new DateTimeImmutable('@100'), endsAt: new DateTimeImmutable('@200'));

        self::assertFalse($announcement->isLiveAt(new DateTimeImmutable('@99')));
        self::assertTrue($announcement->isLiveAt(new DateTimeImmutable('@100')));
        self::assertTrue($announcement->isLiveAt(new DateTimeImmutable('@199')));
        self::assertFalse($announcement->isLiveAt(new DateTimeImmutable('@200')));
    }

    public function testAnOpenPeriod(): void
    {
        $from = new Announcement('a', 'From', startsAt: new DateTimeImmutable('@100'));
        $until = new Announcement('b', 'Until', endsAt: new DateTimeImmutable('@100'));

        self::assertFalse($from->isLiveAt(new DateTimeImmutable('@99')));
        self::assertTrue($from->isLiveAt(new DateTimeImmutable('@100000')));
        self::assertTrue($until->isLiveAt(new DateTimeImmutable('@-100000')));
        self::assertFalse($until->isLiveAt(new DateTimeImmutable('@100')));
    }

    public function testTheEndIsAfterTheStart(): void
    {
        $this->expectExceptionObject(InvalidAnnouncement::because('The announcement "sale" ends after it starts.'));

        new Announcement('sale', 'Sale', startsAt: new DateTimeImmutable('@100'), endsAt: new DateTimeImmutable('@100'));
    }

    public function testInstantsInOtherTimeZonesAreCompared(): void
    {
        $announcement = new Announcement('sale', 'Sale', startsAt: new DateTimeImmutable('2027-01-01 09:00', new DateTimeZone('America/Toronto')), endsAt: new DateTimeImmutable('2027-01-01 15:00:01', new DateTimeZone('UTC')));

        self::assertTrue($announcement->isLiveAt(new DateTimeImmutable('2027-01-01 14:00', new DateTimeZone('UTC'))));
        self::assertFalse($announcement->isLiveAt(new DateTimeImmutable('2027-01-01 13:59', new DateTimeZone('UTC'))));
    }

    public function testIsShownTo(): void
    {
        $now = new DateTimeImmutable('@150');
        $announcement = new Announcement('members', 'Members', startsAt: new DateTimeImmutable('@100'), endsAt: new DateTimeImmutable('@200'), audience: new Audience(Visitors::SignedIn));
        $member = new Visitor('/', true);

        self::assertTrue($announcement->isShownTo($member, $now));
        self::assertFalse($announcement->isShownTo(new Visitor('/'), $now));
        self::assertFalse($announcement->isShownTo($member, new DateTimeImmutable('@200')));
        self::assertFalse($announcement->isShownTo(new Visitor('/', true, dismissals: Dismissals::none()->with($announcement)), $now));
    }

    public function testAnAnnouncementThatMustStayInViewIgnoresDismissals(): void
    {
        $outage = new Announcement('outage', 'Payments are down', Level::Urgent, dismissible: false);
        $visitor = new Visitor('/', dismissals: Dismissals::none()->with($outage));

        self::assertFalse($outage->dismissible);
        self::assertTrue($outage->isShownTo($visitor, new DateTimeImmutable('@0')));
    }

    public function testTheFingerprintFollowsWhatTheVisitorReads(): void
    {
        $link = new AnnouncementLink('/hours', 'See the hours');
        $base = new Announcement('hours', 'New hours', Level::Info, $link);
        $fingerprint = $base->fingerprint();

        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/D', $fingerprint);
        self::assertSame(substr(hash('sha256', "info\0New hours\0/hours\0See the hours"), 0, 16), $fingerprint);
        self::assertSame('hours.'.$fingerprint, $base->dismissalKey());
        self::assertSame($fingerprint, new Announcement('hours', 'New hours', Level::Info, $link, new DateTimeImmutable('@1'), audience: new Audience(Visitors::Guests), dismissible: false)->fingerprint());
        self::assertSame($fingerprint, new Announcement('other', 'New hours', Level::Info, $link)->fingerprint());

        $changed = [
            new Announcement('hours', 'New hours!', Level::Info, $link),
            new Announcement('hours', 'New hours', Level::Warning, $link),
            new Announcement('hours', 'New hours', Level::Info, new AnnouncementLink('/hours/', 'See the hours')),
            new Announcement('hours', 'New hours', Level::Info, new AnnouncementLink('/hours', 'The hours')),
            new Announcement('hours', 'New hours', Level::Info),
        ];

        foreach ($changed as $announcement) {
            self::assertNotSame($fingerprint, $announcement->fingerprint());
        }

        self::assertSame(substr(hash('sha256', "info\0New hours\0\0"), 0, 16), new Announcement('hours', 'New hours')->fingerprint());
    }
}
