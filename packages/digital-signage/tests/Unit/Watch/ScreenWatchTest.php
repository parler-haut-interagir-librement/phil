<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Tests\Unit\Watch;

use Phil\DigitalSignage\Exception\InvalidSignage;
use Phil\DigitalSignage\Screen\Screen;
use Phil\DigitalSignage\Screen\Zone;
use Phil\DigitalSignage\Tests\Support\Make;
use Phil\DigitalSignage\Tests\Support\RecordedAlerts;
use Phil\DigitalSignage\Watch\ContactState;
use Phil\DigitalSignage\Watch\InMemoryScreenContacts;
use Phil\DigitalSignage\Watch\ScreenContact;
use Phil\DigitalSignage\Watch\ScreenWatch;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ScreenWatch::class)]
#[CoversClass(ScreenContact::class)]
#[CoversClass(ContactState::class)]
#[CoversClass(InMemoryScreenContacts::class)]
final class ScreenWatchTest extends TestCase
{
    private MockClock $clock;

    private InMemoryScreenContacts $contacts;

    private RecordedAlerts $alerts;

    private Screen $hall;

    private Screen $door;

    protected function setUp(): void
    {
        $this->clock = new MockClock(Make::at('10:00'));
        $this->contacts = new InMemoryScreenContacts();
        $this->alerts = new RecordedAlerts();
        $this->hall = new Screen('hall', 'Hall', [Zone::Clock]);
        $this->door = new Screen('door', 'Door', [Zone::Clock]);
    }

    public function testWhereEachScreenStands(): void
    {
        $watch = $this->watch();
        $watch->heard($this->hall);

        $this->clock->sleep(900);

        self::assertEquals(
            [new ScreenContact($this->hall, ContactState::Responding, Make::at('10:00')), new ScreenContact($this->door, ContactState::Never, null)],
            $watch->contacts([$this->hall, $this->door]),
        );

        $this->clock->sleep(1);
        $watch->heard($this->door);

        self::assertEquals(
            [ContactState::Silent, ContactState::Responding],
            array_map(static fn (ScreenContact $contact): ContactState => $contact->state, $watch->contacts([$this->hall, $this->door])),
        );
    }

    public function testTheTeamIsToldOnceForEachSilence(): void
    {
        $watch = $this->watch();
        $watch->heard($this->hall);

        $this->clock->sleep(900);

        self::assertSame([], $watch->alert([$this->hall, $this->door]));

        $this->clock->sleep(60);

        self::assertSame(['hall'], $watch->alert([$this->door, $this->hall]));
        self::assertSame([], $watch->alert([$this->hall]));
        self::assertSame([], $this->watch()->alert([$this->hall]));

        $watch->heard($this->hall);

        self::assertSame([], $watch->alert([$this->hall]));

        $this->clock->sleep(1_000);
        $watch->heard($this->door);

        self::assertSame(['hall'], $watch->alert([$this->hall, $this->door]));
        self::assertSame([['hall', '10:00'], ['hall', '10:16']], $this->alerts->told);
    }

    public function testEverySilentScreenIsTold(): void
    {
        $watch = $this->watch();
        $watch->heard($this->hall);
        $watch->heard($this->door);
        $watch->alert([$this->hall]);

        $this->clock->sleep(1_000);
        $watch->alert([$this->hall]);

        self::assertSame(['door'], $watch->alert([$this->hall, $this->door]));

        $watch->heard($this->hall);
        $watch->heard($this->door);

        $this->clock->sleep(1_000);

        self::assertSame(['hall', 'door'], $watch->alert([$this->hall, $this->door]));
    }

    public function testAnEarlierInstantNeverReplacesALaterOne(): void
    {
        $this->contacts->record('hall', Make::at('10:05'));
        $this->contacts->record('hall', Make::at('10:01'));

        self::assertEquals(Make::at('10:05'), $this->contacts->last('hall'));
        self::assertNull($this->contacts->last('door'));
    }

    public function testAnAlertIsNotTakenWhenTheScreenAskedAgain(): void
    {
        $this->contacts->record('hall', Make::at('10:05'));

        self::assertFalse($this->contacts->claimAlert('hall', Make::at('10:00')));
        self::assertTrue($this->contacts->claimAlert('hall', Make::at('10:05')));
        self::assertFalse($this->contacts->claimAlert('hall', Make::at('10:05')));
        self::assertFalse($this->contacts->claimAlert('door', Make::at('10:05')));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function provideRefusedDelays(): iterable
    {
        yield 'the time between two requests' => [300];
        yield 'over a day' => [86_401];
    }

    #[DataProvider('provideRefusedDelays')]
    public function testTheDelayIsLongerThanARefreshAndADayAtMost(int $seconds): void
    {
        $this->watch(301);
        $this->watch(86_400);

        $this->expectExceptionObject(InvalidSignage::because('A screen is silent after more than 300 seconds and 86400 at most.'));
        $this->watch($seconds);
    }

    private function watch(int $silentAfterSeconds = ScreenWatch::DEFAULT_SILENT_AFTER_SECONDS): ScreenWatch
    {
        return new ScreenWatch($this->clock, $this->contacts, $this->alerts, $silentAfterSeconds);
    }
}
