<?php

declare(strict_types=1);

namespace Phil\AnnouncementBar\Tests\Unit;

use Phil\AnnouncementBar\Announcement;
use Phil\AnnouncementBar\Dismissals;
use Phil\AnnouncementBar\Exception\InvalidAnnouncement;
use Phil\AnnouncementBar\Visitor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Visitor::class)]
final class VisitorTest extends TestCase
{
    public function testAGuestByDefault(): void
    {
        $visitor = new Visitor('/events?page=2#top');

        self::assertSame('/events', $visitor->path);
        self::assertFalse($visitor->signedIn);
        self::assertSame([], $visitor->roles);
        self::assertNull($visitor->locale);
        self::assertCount(0, $visitor->dismissals);
    }

    public function testASignedInVisitor(): void
    {
        $dismissals = Dismissals::none()->with(new Announcement('sale', 'Sale'));
        $visitor = new Visitor('/', true, ['a' => 'ROLE_USER', 'b' => 'ROLE_STAFF'], 'fr_CA', $dismissals);

        self::assertTrue($visitor->signedIn);
        self::assertSame(['ROLE_USER', 'ROLE_STAFF'], $visitor->roles);
        self::assertSame('fr-ca', $visitor->locale);
        self::assertSame($dismissals, $visitor->dismissals);
    }

    public function testRolesAreBounded(): void
    {
        $roles = array_map(static fn (int $i): string => 'ROLE_'.$i, range(1, Visitor::MAX_ROLES));

        self::assertCount(Visitor::MAX_ROLES, new Visitor('/', true, $roles)->roles);

        $this->expectExceptionObject(InvalidAnnouncement::because('A visitor is compared on at most 100 roles.'));

        new Visitor('/', true, [...$roles, 'ROLE_MORE']);
    }

    public function testARoleIsChecked(): void
    {
        $this->expectExceptionObject(InvalidAnnouncement::because('The role is 1 to 100 visible ASCII characters, without spaces.'));

        new Visitor('/', true, ['ROLE USER']);
    }

    public function testThePathIsChecked(): void
    {
        $this->expectException(InvalidAnnouncement::class);

        new Visitor('events');
    }

    public function testTheLocaleIsChecked(): void
    {
        $this->expectException(InvalidAnnouncement::class);

        new Visitor('/', locale: 'french');
    }
}
