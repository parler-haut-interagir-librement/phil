<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Tests\Unit\Screen;

use DateTimeZone;
use Phil\DigitalSignage\Announcement\Announcement;
use Phil\DigitalSignage\Announcement\Priority;
use Phil\DigitalSignage\Programme\Programme;
use Phil\DigitalSignage\Screen\Screen;
use Phil\DigitalSignage\Screen\ScreenBroadcaster;
use Phil\DigitalSignage\Screen\ScreenComposer;
use Phil\DigitalSignage\Screen\ScreenUpdates;
use Phil\DigitalSignage\Screen\Snapshot;
use Phil\DigitalSignage\Screen\Zone;
use Phil\DigitalSignage\Tests\Support\FixedSources;
use Phil\DigitalSignage\Tests\Support\Make;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ScreenComposer::class)]
#[CoversClass(Snapshot::class)]
#[CoversClass(ScreenBroadcaster::class)]
final class ScreenComposerTest extends TestCase
{
    public function testASnapshotHoldsTheZonesOfItsScreen(): void
    {
        $sources = $this->sources();
        $screen = new Screen('hall', 'Hall', Zone::cases(), ['A'], 'America/Toronto', 60);

        $snapshot = new ScreenComposer(new MockClock(Make::at('10:30')), $sources, $sources, $sources)->compose($screen);

        self::assertEquals(Make::at('10:30'), $snapshot->generatedAt);
        self::assertEquals(Make::at('10:35'), $snapshot->refreshAt);
        self::assertSame([[Make::at('10:30')->format('c'), Make::at('11:30')->format('c')]], array_map(static fn (array $window): array => [$window[0]->format('c'), $window[1]->format('c')], $sources->windows));
        self::assertSame(['programme' => 1, 'posts' => 1, 'announcements' => 1], $sources->asked);
        self::assertNull($snapshot->takeover);

        $values = $snapshot->toArray();
        self::assertSame(['id' => 'hall', 'title' => 'Hall', 'timeZone' => 'America/Toronto', 'zones' => ['clock', 'programme', 'on-duty', 'missing-shifts', 'announcements']], $values['screen']);
        self::assertSame([['id' => 'n2', 'text' => 'Two', 'priority' => 'normal'], ['id' => 'n1', 'text' => 'One', 'priority' => 'normal'], ['id' => 'n0', 'text' => 'Zero', 'priority' => 'normal']], $values['announcements']);
        self::assertNull($values['takeover']);
        self::assertSame([$snapshot->rooms[0]->toArray()], $values['rooms']);
        self::assertSame('1', $snapshot->rooms[0]->current?->id);
        self::assertSame([Make::post('desk', '10:00', '12:00', 2, 1)->toArray()], $values['onDuty']);
        self::assertSame([Make::post('desk', '10:00', '12:00', 2, 1)->toArray()], $values['missing']);
        self::assertSame(1, $values['missingPlaces']);
        self::assertSame('2026-07-04T10:30:00+00:00', $values['generatedAt']);
        self::assertSame('2026-07-04T10:35:00+00:00', $values['refreshAt']);
        self::assertSame($snapshot->version, $values['version']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $snapshot->version);
    }

    public function testAScreenAsksOnlyTheSourcesOfItsZones(): void
    {
        $sources = $this->sources();
        $snapshot = new ScreenComposer(new MockClock(Make::at('10:30')), $sources, $sources, $sources)->compose(new Screen('hall', 'Hall', [Zone::Clock]));

        self::assertSame(['programme' => 0, 'posts' => 0, 'announcements' => 1], $sources->asked);
        self::assertSame([], $snapshot->rooms);
        self::assertNull($snapshot->coverage);
        self::assertSame([], $snapshot->announcements);
        self::assertEquals(Make::at('10:35'), $snapshot->refreshAt);

        $values = $snapshot->toArray();
        self::assertSame([[], [], [], 0], [$values['rooms'], $values['onDuty'], $values['missing'], $values['missingPlaces']]);

        $sources = $this->sources();
        new ScreenComposer(new MockClock(Make::at('10:30')), $sources, $sources, $sources)->compose(new Screen('hall', 'Hall', [Zone::MissingShifts]));
        self::assertSame(['programme' => 0, 'posts' => 1, 'announcements' => 1], $sources->asked);
    }

    public function testAScreenWithoutSourcesWaitsFiveMinutes(): void
    {
        $snapshot = new ScreenComposer(new MockClock(Make::at('10:30')))->compose(new Screen('hall', 'Hall', Zone::cases()));

        self::assertSame([], $snapshot->rooms);
        self::assertNull($snapshot->coverage);
        self::assertEquals(Make::at('10:35'), $snapshot->refreshAt);
        self::assertSame([], new ScreenComposer(new MockClock(Make::at('10:30')), new FixedSources())->compose(new Screen('hall', 'Hall', [Zone::Programme]))->rooms);
    }

    public function testTheRefreshIsTheFirstChangeOfAnyZone(): void
    {
        $clock = new MockClock(Make::at('10:58'));
        $sources = $this->sources();
        $composer = new ScreenComposer($clock, $sources, $sources, $sources);

        self::assertEquals(Make::at('11:00'), $composer->compose(new Screen('hall', 'Hall', [Zone::Programme]))->refreshAt);
        self::assertEquals(Make::at('11:03'), $composer->compose(new Screen('hall', 'Hall', [Zone::OnDuty]))->refreshAt);

        $clock->modify('11:28');
        self::assertEquals(Make::at('11:30'), $composer->compose(new Screen('hall', 'Hall', [Zone::OnDuty]))->refreshAt);
        self::assertEquals(Make::at('11:33'), $composer->compose(new Screen('hall', 'Hall', [Zone::OnDuty], [], 'UTC', 0))->refreshAt);
        self::assertEquals(Make::at('11:33'), $composer->compose(new Screen('hall', 'Hall', [Zone::Programme]))->refreshAt);

        $clock->modify('11:42');
        self::assertEquals(Make::at('11:45'), $composer->compose(new Screen('hall', 'Hall', [Zone::Announcements]))->refreshAt);
        self::assertEquals(Make::at('11:45'), $composer->compose(new Screen('hall', 'Hall', [Zone::Clock]))->refreshAt);
    }

    public function testAnUrgentAnnouncementTakesOverEveryScreenItTargets(): void
    {
        $sources = $this->sources();
        $sources->announcements[] = new Announcement('fire', 'Leave by the nearest exit', Priority::Urgent);
        $composer = new ScreenComposer(new MockClock(Make::at('10:30')), $sources, $sources, $sources);

        $snapshot = $composer->compose(new Screen('hall', 'Hall', [Zone::Clock]));

        self::assertSame('fire', $snapshot->takeover?->id);
        self::assertSame(['id' => 'fire', 'text' => 'Leave by the nearest exit', 'priority' => 'urgent'], $snapshot->toArray()['takeover']);
        self::assertSame(['fire', 'n2', 'n1'], array_map(static fn (Announcement $announcement): string => $announcement->id, $composer->compose(new Screen('hall', 'Hall', [Zone::Announcements]))->announcements));
    }

    public function testTheVersionChangesOnlyWithWhatTheScreenShows(): void
    {
        $clock = new MockClock(Make::at('10:30'));
        $sources = $this->sources();
        $composer = new ScreenComposer($clock, $sources, $sources, $sources);
        $screen = new Screen('hall', 'Hall é', Zone::cases(), [], 'America/Toronto');
        $first = $composer->compose($screen);
        $clock->modify('+1 minute');

        self::assertSame($first->version, $composer->compose($screen)->version);
        self::assertNotEquals($first->generatedAt, $composer->compose($screen)->generatedAt);

        $clock->modify('11:01');
        self::assertNotSame($first->version, $composer->compose($screen)->version);
        self::assertNotSame($first->version, $composer->compose(new Screen('hall', 'Hall', Zone::cases(), [], 'America/Toronto'))->version);
        self::assertSame(hash('sha256', json_encode(array_diff_key($first->toArray(), ['generatedAt' => 0, 'refreshAt' => 0, 'version' => 0]), \JSON_THROW_ON_ERROR)), $first->version);
    }

    public function testTheBroadcasterTellsAScreenOnlyWhenItsVersionChanged(): void
    {
        $clock = new MockClock(Make::at('10:30'));
        $sources = $this->sources();
        $updates = new class implements ScreenUpdates {
            /** @var list<string> */
            public array $told = [];

            public function publish(Snapshot $snapshot): void
            {
                $this->told[] = $snapshot->screen->id;
            }
        };
        $broadcaster = new ScreenBroadcaster(new ScreenComposer($clock, $sources, $sources, $sources), $updates);
        $screens = [new Screen('hall', 'Hall', [Zone::Programme]), new Screen('desk', 'Desk', [Zone::OnDuty])];

        self::assertSame(['hall', 'desk'], $broadcaster->broadcast($screens));
        self::assertSame([], $broadcaster->broadcast($screens));

        $clock->modify('+30 minutes');
        self::assertSame(['hall'], $broadcaster->broadcast($screens));
        self::assertSame(['hall', 'desk', 'hall'], $updates->told);
    }

    private function sources(): FixedSources
    {
        return new FixedSources(
            new Programme('Con', new DateTimeZone('UTC'), ['A', 'B'], [Make::talk('1', 'A', '10:00', '11:00'), Make::talk('2', 'B', '10:00', '11:15')]),
            [Make::post('desk', '10:00', '12:00', 2, 1), Make::post('door', '12:30', '13:00', 1, 1)],
            [
                new Announcement('n0', 'Zero', Priority::Normal, Make::at('08:00')),
                new Announcement('n1', 'One', Priority::Normal, Make::at('09:00')),
                new Announcement('n2', 'Two', Priority::Normal, Make::at('10:00'), Make::at('11:45')),
                new Announcement('n3', 'Three', Priority::Normal, Make::at('07:00')),
                new Announcement('other', 'Other', Priority::Urgent, null, null, ['door']),
            ],
        );
    }

    public function testAScreenWaitsFiveMinutesWhenTheClocksGoBack(): void
    {
        $clock = new MockClock('2026-11-01 01:58:00', 'America/Toronto');

        self::assertSame($clock->now()->getTimestamp() + 300, new ScreenComposer($clock)->compose(new Screen('hall', 'Hall', Zone::cases()))->refreshAt->getTimestamp());
    }
}
