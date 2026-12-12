<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\LiveStreamBundle\Domain\Event\StreamEnded;
use Phil\LiveStreamBundle\Domain\Event\StreamWentLive;
use Phil\LiveStreamBundle\Domain\Exception\InvalidLiveStream;
use Phil\LiveStreamBundle\Domain\Model\LiveStream;
use Phil\LiveStreamBundle\Domain\StreamPhase;
use Phil\LiveStreamBundle\Domain\ValueObject\Channel;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LiveStream::class)]
#[CoversClass(StreamWentLive::class)]
#[CoversClass(StreamEnded::class)]
#[CoversClass(InvalidLiveStream::class)]
final class LiveStreamTest extends TestCase
{
    public function testAnAnnouncedStream(): void
    {
        $poster = Url::fromString('https://example.com/poster.jpg');
        $stream = new LiveStream('session-12', "  The  ruins\nof Arrakeen ", Channel::twitch('gnome'), new DateTimeImmutable('2026-12-12T19:00:00-05:00'), $poster);

        self::assertSame('session-12', $stream->id);
        self::assertSame('The ruins of Arrakeen', $stream->title);
        self::assertSame($poster, $stream->poster);
        self::assertSame(StreamPhase::Upcoming, $stream->phase());
        self::assertNull($stream->startedAt());
        self::assertNull($stream->endedAt());
        self::assertNull($stream->replay());
    }

    public function testAStreamThatStartsLateStaysAnnounced(): void
    {
        $stream = $this->stream();

        self::assertNull($stream->recordStatus(false, new DateTimeImmutable('2026-12-12T19:10:00-05:00')));
        self::assertSame(StreamPhase::Upcoming, $stream->phase());
    }

    public function testOnTheAirThenOverThenArchived(): void
    {
        $stream = $this->stream();
        $start = new DateTimeImmutable('2026-12-12T19:02:00-05:00');
        $end = new DateTimeImmutable('2026-12-12T21:30:00-05:00');

        self::assertEquals(new StreamWentLive('session-12', $start, false), $stream->recordStatus(true, $start));
        self::assertSame(StreamPhase::Live, $stream->phase());
        self::assertSame($start, $stream->startedAt());
        self::assertNull($stream->recordStatus(true, new DateTimeImmutable('2026-12-12T19:03:00-05:00')));

        self::assertEquals(new StreamEnded('session-12', $end), $stream->recordStatus(false, $end));
        self::assertSame(StreamPhase::Ended, $stream->phase());
        self::assertSame($end, $stream->endedAt());
        self::assertNull($stream->recordStatus(false, new DateTimeImmutable('2026-12-12T21:31:00-05:00')));
        self::assertSame($end, $stream->endedAt());

        $recording = Url::fromString('https://cdn.example.com/session-12/index.m3u8');
        $stream->publishReplay($recording);

        self::assertSame(StreamPhase::Replay, $stream->phase());
        self::assertSame($recording, $stream->replay());
    }

    public function testAStreamBackOnTheAirResumesFromItsStart(): void
    {
        $stream = $this->stream();
        $start = new DateTimeImmutable('2026-12-12T19:02:00-05:00');
        $back = new DateTimeImmutable('2026-12-12T19:20:00-05:00');
        $stream->recordStatus(true, $start);
        $stream->recordStatus(false, new DateTimeImmutable('2026-12-12T19:15:00-05:00'));
        $stream->publishReplay(Url::fromString('https://cdn.example.com/session-12/index.m3u8'));

        self::assertEquals(new StreamWentLive('session-12', $back, true), $stream->recordStatus(true, $back));
        self::assertSame(StreamPhase::Live, $stream->phase());
        self::assertSame($start, $stream->startedAt());
        self::assertNull($stream->endedAt());
        self::assertNull($stream->replay());
    }

    public function testAReplayWaitsForTheEnd(): void
    {
        $stream = $this->stream();
        $stream->recordStatus(true, new DateTimeImmutable('2026-12-12T19:02:00-05:00'));

        $this->expectExceptionObject(InvalidLiveStream::because('A replay is published once the stream has ended.'));

        $stream->publishReplay(Url::fromString('https://cdn.example.com/session-12/index.m3u8'));
    }

    #[DataProvider('badIds')]
    public function testTheIdentifier(string $id): void
    {
        $this->expectExceptionObject(InvalidLiveStream::because('A stream identifier is 1 to 64 letters, digits, "-" or "_".'));

        new LiveStream($id, 'Title', Channel::twitch('gnome'), new DateTimeImmutable());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badIds(): iterable
    {
        yield 'empty' => [''];
        yield 'sixty-five' => [str_repeat('a', 65)];
        yield 'a space' => ['a b'];
        yield 'a newline after' => ["a\n"];
    }

    public function testSixtyFourCharactersAreAnIdentifier(): void
    {
        self::assertSame(str_repeat('a', 64), new LiveStream(str_repeat('a', 64), 'Title', Channel::twitch('gnome'), new DateTimeImmutable())->id);
    }

    #[DataProvider('badTitles')]
    public function testTheTitle(string $title): void
    {
        $this->expectExceptionObject(InvalidLiveStream::because('A stream title is 1 to 200 characters of UTF-8.'));

        new LiveStream('a', $title, Channel::twitch('gnome'), new DateTimeImmutable());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badTitles(): iterable
    {
        yield 'blank' => [" \n "];
        yield 'too long' => [str_repeat('é', 201)];
        yield 'not UTF-8' => ["Caf\xE9"];
    }

    public function testTwoHundredCharactersAreATitle(): void
    {
        self::assertSame(str_repeat('é', 200), new LiveStream('a', str_repeat('é', 200), Channel::twitch('gnome'), new DateTimeImmutable())->title);
    }

    private function stream(): LiveStream
    {
        return new LiveStream('session-12', 'The ruins of Arrakeen', Channel::twitch('gnome'), new DateTimeImmutable('2026-12-12T19:00:00-05:00'));
    }
}
