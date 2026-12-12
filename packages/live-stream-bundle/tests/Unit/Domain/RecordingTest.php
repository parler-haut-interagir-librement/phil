<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\LiveStreamBundle\Domain\Exception\InvalidLiveStream;
use Phil\LiveStreamBundle\Domain\Service\MediaPlaylistReader;
use Phil\LiveStreamBundle\Domain\ValueObject\Gap;
use Phil\LiveStreamBundle\Domain\ValueObject\RecordedSegment;
use Phil\LiveStreamBundle\Domain\ValueObject\Recording;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Recording::class)]
#[CoversClass(RecordedSegment::class)]
#[CoversClass(Gap::class)]
#[CoversClass(InvalidLiveStream::class)]
final class RecordingTest extends TestCase
{
    /**
     * Two consecutive segments of six seconds missing from 12 min 30 s make one interruption, to 12 min 42 s.
     */
    public function testTwoMissingSegmentsAreOneInterruption(): void
    {
        $recording = $this->recording();

        self::assertEquals([new Gap(750_000, 762_000)], $recording->gaps());
        self::assertSame(12_000, $recording->gaps()[0]->duration());
        self::assertSame(762_000, $recording->resumeFrom(750_000));
        self::assertSame(762_000, $recording->resumeFrom(761_999));
        self::assertSame(762_000, $recording->resumeFrom(762_000));
        self::assertSame(749_999, $recording->resumeFrom(749_999));
    }

    /**
     * A question asked 13 minutes into the stream is 13 minutes into the replay: the missing part kept its length.
     */
    public function testAQuestionLinksToItsMoment(): void
    {
        $recording = $this->recording();
        $offset = $recording->offsetAt(new DateTimeImmutable('2026-12-12T19:15:00-05:00'));

        self::assertSame(780_000, $offset);
        self::assertSame('t=780', Recording::timeFragment($offset));
        self::assertSame(0, $recording->offsetAt(new DateTimeImmutable('2026-12-12T19:02:00-05:00')));
        self::assertSame(1_499_999, $recording->offsetAt(new DateTimeImmutable('2026-12-12T19:26:59.999-05:00')));
        self::assertNull($recording->offsetAt(new DateTimeImmutable('2026-12-12T19:01:59.999-05:00')));
        self::assertNull($recording->offsetAt(new DateTimeImmutable('2026-12-12T19:27:00-05:00')));
    }

    public function testAnUndatedRecordingPlacesNoInstant(): void
    {
        self::assertNull(new Recording([new RecordedSegment(0, 6000, false)], null, true)->offsetAt(new DateTimeImmutable()));
    }

    public function testGapsAtBothEnds(): void
    {
        $recording = new Recording([
            new RecordedSegment(0, 6000, true),
            new RecordedSegment(6000, 6000, false),
            new RecordedSegment(12000, 6000, true),
            new RecordedSegment(18000, 4000, true),
        ], null, false);

        self::assertEquals([new Gap(0, 6000), new Gap(12000, 22000)], $recording->gaps());
        self::assertSame(6000, $recording->resumeFrom(0));
        self::assertNull($recording->resumeFrom(12000));
        self::assertNull($recording->resumeFrom(30000));
        self::assertSame(22000, $recording->duration());
    }

    public function testAnEmptyRecording(): void
    {
        $recording = new Recording([], new DateTimeImmutable(), false);

        self::assertSame(0, $recording->duration());
        self::assertSame([], $recording->gaps());
        self::assertNull($recording->resumeFrom(0));
        self::assertNull($recording->offsetAt(new DateTimeImmutable()));
    }

    public function testTheTimeFragment(): void
    {
        self::assertSame('t=0', Recording::timeFragment(0));
        self::assertSame('t=750.5', Recording::timeFragment(750_500));
        self::assertSame('t=0.05', Recording::timeFragment(50));
        self::assertSame('t=1.001', Recording::timeFragment(1001));
    }

    public function testANegativePlaceHasNoFragment(): void
    {
        $this->expectExceptionObject(InvalidLiveStream::because('A place in a recording is not negative.'));

        Recording::timeFragment(-1);
    }

    private function recording(): Recording
    {
        $playlist = "#EXTM3U\n#EXT-X-TARGETDURATION:6\n#EXT-X-PROGRAM-DATE-TIME:2026-12-12T19:02:00.000-05:00\n";

        for ($index = 0; $index < 250; ++$index) {
            $playlist .= (125 === $index || 126 === $index ? "#EXT-X-GAP\n" : '')."#EXTINF:6.000,\nseg-{$index}.ts\n";
        }

        return new MediaPlaylistReader()->read($playlist."#EXT-X-ENDLIST\n");
    }
}
