<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\LiveStreamBundle\Application\StatusRefresher;
use Phil\LiveStreamBundle\Domain\Event\StreamEnded;
use Phil\LiveStreamBundle\Domain\Event\StreamWentLive;
use Phil\LiveStreamBundle\Domain\Model\LiveStream;
use Phil\LiveStreamBundle\Domain\StreamPhase;
use Phil\LiveStreamBundle\Domain\ValueObject\Channel;
use Phil\LiveStreamBundle\Tests\Fixture\ScriptedLiveStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[CoversClass(StatusRefresher::class)]
final class StatusRefresherTest extends TestCase
{
    public function testTheChangesAreRecordedAndDispatched(): void
    {
        $status = new ScriptedLiveStatus(true);
        $events = [];
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(StreamWentLive::class, static function (StreamWentLive $event) use (&$events): void {
            $events[] = $event;
        });
        $dispatcher->addListener(StreamEnded::class, static function (StreamEnded $event) use (&$events): void {
            $events[] = $event;
        });
        $clock = new MockClock('2026-12-12T19:02:00-05:00');
        $refresher = new StatusRefresher($status, $clock, $dispatcher);
        $stream = $this->stream();

        self::assertSame(StreamPhase::Live, $refresher->refresh($stream));
        self::assertSame(StreamPhase::Live, $refresher->refresh($stream));
        $status->online = false;
        $clock->sleep(60);
        self::assertSame(StreamPhase::Ended, $refresher->refresh($stream));

        self::assertEquals([
            new StreamWentLive('s', new DateTimeImmutable('2026-12-12T19:02:00-05:00'), false),
            new StreamEnded('s', new DateTimeImmutable('2026-12-12T19:03:00-05:00')),
        ], $events);
    }

    public function testAnUnansweredCheckChangesNothing(): void
    {
        $stream = $this->stream();

        self::assertSame(StreamPhase::Upcoming, new StatusRefresher(new ScriptedLiveStatus(null), new MockClock())->refresh($stream));
        self::assertNull($stream->startedAt());
    }

    public function testWithoutDispatcher(): void
    {
        $stream = $this->stream();

        self::assertSame(StreamPhase::Live, new StatusRefresher(new ScriptedLiveStatus(true), new MockClock('2026-12-12T19:05:00-05:00'))->refresh($stream));
        self::assertEquals(new DateTimeImmutable('2026-12-12T19:05:00-05:00'), $stream->startedAt());
    }

    private function stream(): LiveStream
    {
        return new LiveStream('s', 'Session', Channel::twitch('gnome'), new DateTimeImmutable('2026-12-12T19:00:00-05:00'));
    }
}
