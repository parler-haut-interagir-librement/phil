<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Tests\Unit\Adapters;

use Phil\DigitalSignage\Coverage\Post;
use Phil\DigitalSignage\Coverage\VolunteerNames;
use Phil\DigitalSignage\Exception\InvalidSignage;
use Phil\DigitalSignage\Mercure\MercureScreenUpdates;
use Phil\DigitalSignage\Pwa\ScreenPrecache;
use Phil\DigitalSignage\Screen\Screen;
use Phil\DigitalSignage\Screen\Snapshot;
use Phil\DigitalSignage\Screen\Zone;
use Phil\DigitalSignage\Shifts\RosterPosts;
use Phil\DigitalSignage\Tests\Support\Make;
use Phil\Shifts\Roster\Place;
use Phil\Shifts\Roster\PlaceStatus;
use Phil\Shifts\Roster\Roster;
use Phil\Shifts\Shift\Shift;
use Phil\Shifts\Shift\ShiftKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mercure\Jwt\StaticTokenProvider;
use Symfony\Component\Mercure\MockHub;
use Symfony\Component\Mercure\ProtocolVersion;
use Symfony\Component\Mercure\Update;

#[CoversClass(ScreenPrecache::class)]
#[CoversClass(MercureScreenUpdates::class)]
#[CoversClass(RosterPosts::class)]
final class AdaptersTest extends TestCase
{
    public function testTheScreensPagesArePrecached(): void
    {
        $screens = [new Screen('hall', 'Hall', [Zone::Clock]), new Screen('room-a', 'Room A', [Zone::Clock])];

        self::assertSame(['/screens/hall', '/screens/room-a'], [...new ScreenPrecache($screens)->urls()]);
        self::assertSame(['/signage/hall/page', '/signage/room-a/page'], [...new ScreenPrecache($screens, '/signage/{id}/page')->urls()]);
    }

    public function testAPrecachedPathStartsWithASlashAndHoldsTheIdentifier(): void
    {
        foreach (['screens/{id}', '/screens/hall'] as $path) {
            try {
                new ScreenPrecache([], $path);
                self::fail($path);
            } catch (InvalidSignage $refused) {
                self::assertSame('The path of a screen starts with / and holds {id}.', $refused->getMessage());
            }
        }
    }

    public function testAnUpdateTellsTheVersionAndTheRefreshOnly(): void
    {
        $published = [];
        $hub = new MockHub('https://hub.test/.well-known/mercure', new StaticTokenProvider('t'), static function (Update $update) use (&$published): string {
            $published[] = $update;

            return 'id';
        });
        $screen = new Screen('hall', 'Hall', [Zone::OnDuty]);
        $snapshot = new Snapshot($screen, Make::at('10:00'), Make::at('10:05'));
        $updates = new MercureScreenUpdates($hub);

        $updates->publish($snapshot);

        self::assertCount(1, $published);
        self::assertSame(['phil-digital-signage/screens/hall'], $published[0]->getTopics());
        self::assertSame('{"version":"'.$snapshot->version.'","refreshAt":"2026-07-04T10:05:00+00:00"}', $published[0]->getData());
        self::assertFalse($published[0]->isPrivate());
        self::assertSame('https://hub.test/.well-known/mercure?match=phil-digital-signage%2Fscreens%2Fhall', $updates->subscribeUrl($screen));
        self::assertSame('https://signage.test/hall', new MercureScreenUpdates($hub, 'https://signage.test/{id}')->topic($screen));
    }

    public function testTheSubscribeAddressKeepsTheQueryOfTheHub(): void
    {
        $hub = new MockHub('https://hub.test/mercure', new StaticTokenProvider('t'), static fn (Update $update): string => 'id', publicUrl: 'https://public.test/mercure?a=1');

        self::assertSame('https://public.test/mercure?a=1&match=screens%2Fhall', new MercureScreenUpdates($hub, 'screens/{id}')->subscribeUrl(new Screen('hall', 'Hall', [Zone::Clock])));
    }

    public function testAHubOfTheFormerProtocolIsGivenTheTopicParameter(): void
    {
        $hub = new MockHub('https://hub.test/mercure', new StaticTokenProvider('t'), static fn (Update $update): string => 'id', protocolVersion: ProtocolVersion::Legacy);

        self::assertSame('https://hub.test/mercure?topic=screens%2Fhall', new MercureScreenUpdates($hub, 'screens/{id}')->subscribeUrl(new Screen('hall', 'Hall', [Zone::Clock])));
    }

    public function testATopicHoldsTheIdentifier(): void
    {
        $this->expectExceptionObject(InvalidSignage::because('The topic of a screen holds {id}.'));

        new MercureScreenUpdates(new MockHub('https://hub.test', new StaticTokenProvider('t'), static fn (Update $update): string => 'id'), 'screens/hall');
    }

    public function testRostersAreReadAsPosts(): void
    {
        $shift = new Shift('aid', 'First aid', ShiftKind::Fixed, Make::at('10:00'), Make::at('12:00'), capacity: 3, reserve: 1, critical: true, location: 'Tent');
        $roster = new Roster($shift, [
            new Place('ada', PlaceStatus::Confirmed, Make::at('08:00')),
            new Place('bob', PlaceStatus::Reserve, Make::at('08:00')),
            new Place('cy', PlaceStatus::Confirmed, Make::at('08:00')),
            new Place('di', PlaceStatus::Confirmed, Make::at('08:00')),
        ]);
        $names = new class implements VolunteerNames {
            public function nameOf(string $volunteer): ?string
            {
                return ['ada' => 'Ada', 'cy' => 'Cy', 'di' => ''][$volunteer] ?? null;
            }
        };

        $bar = Roster::open(new Shift('bar', 'Bar', ShiftKind::Fixed, Make::at('10:00'), Make::at('11:00')));

        self::assertEquals([
            new Post('aid', 'First aid', Make::at('10:00'), Make::at('12:00'), 3, 3, true, 'Tent', ['Ada', 'Cy']),
            new Post('bar', 'Bar', Make::at('10:00'), Make::at('11:00'), 1, 0),
        ], new RosterPosts($names)->posts([$roster, $bar]));
        self::assertSame([], new RosterPosts()->posts([$roster])[0]->onDuty);
        self::assertSame(1, new RosterPosts()->posts([Roster::open(new Shift('bar', 'Bar', ShiftKind::Fixed, Make::at('10:00'), Make::at('11:00')))])[0]->capacity);
    }
}
