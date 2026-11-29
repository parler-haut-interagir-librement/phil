<?php

declare(strict_types=1);

namespace Phil\ReadingProgress\Tests\Unit;

use DateTimeImmutable;
use JsonException;
use Phil\ReadingProgress\Anchoring;
use Phil\ReadingProgress\Block;
use Phil\ReadingProgress\Document;
use Phil\ReadingProgress\Exception\InvalidPosition;
use Phil\ReadingProgress\Exception\InvalidProgress;
use Phil\ReadingProgress\Position;
use Phil\ReadingProgress\Progress;
use Phil\ReadingProgress\ProgressUpdate;
use Phil\ReadingProgress\ReadingCompleted;
use Phil\ReadingProgress\ReadingStarted;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Progress::class)]
#[CoversClass(ProgressUpdate::class)]
#[CoversClass(ReadingStarted::class)]
#[CoversClass(ReadingCompleted::class)]
#[CoversClass(InvalidProgress::class)]
final class ProgressTest extends TestCase
{
    private function document(): Document
    {
        // 11, 0 and 10 characters: a weight of 24.
        return new Document('chapter-1', [new Block('a', 'Hello world'), new Block('b'), new Block('c', 'abcdefghij')]);
    }

    public function testNone(): void
    {
        $none = Progress::none();

        self::assertNull($none->position);
        self::assertSame(0, $none->furthestPercent);
        self::assertNull($none->updatedAt);
        self::assertNull($none->completedAt);
        self::assertFalse($none->isStarted());
        self::assertFalse($none->isCompleted());
        self::assertSame('{"block":null,"offset":0,"quote":"","percent":0,"updated":null,"completed":null}', $none->toString());
        self::assertTrue($none->resume($this->document())->isLost());
        self::assertSame(Anchoring::Lost, $none->resume($this->document())->anchoring);
    }

    public function testTheFirstPositionStartsTheReading(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $position = new Position('a', 6, 'world');

        $update = Progress::none()->record($this->document(), 'reader-7', $position, $at);

        self::assertSame($position, $update->progress->position);
        self::assertSame(29, $update->progress->furthestPercent);
        self::assertSame($at, $update->progress->updatedAt);
        self::assertNull($update->progress->completedAt);
        self::assertTrue($update->progress->isStarted());
        self::assertEquals([new ReadingStarted('chapter-1', 'reader-7', $at)], $update->events);
        self::assertSame('{"block":"a","offset":6,"quote":"world","percent":29,"updated":1800000000,"completed":null}', $update->progress->toString());
    }

    public function testGoingBackKeepsTheFurthestPercent(): void
    {
        $document = $this->document();
        $further = Progress::none()->record($document, 'r', new Position('c', 5), new DateTimeImmutable('@1800000000'))->progress;
        $back = new Position('a', 1);

        $update = $further->record($document, 'r', $back, new DateTimeImmutable('@1800000060'));

        self::assertSame($back, $update->progress->position);
        self::assertSame(79, $update->progress->furthestPercent);
        self::assertSame([], $update->events);
        self::assertSame(1800000060, $update->progress->updatedAt?->getTimestamp());
    }

    public function testCompletionComesOnceAtTheCompletionPercent(): void
    {
        $document = $this->document();
        $start = new DateTimeImmutable('@1800000000');
        $end = new DateTimeImmutable('@1800000300');
        $started = Progress::none()->record($document, 'r', new Position('c', 8), $start, 95)->progress;

        self::assertFalse($started->isCompleted(), '91 % is below 95 %');

        $update = $started->record($document, 'r', new Position('c', 9), $end, 95);

        self::assertTrue($update->progress->isCompleted());
        self::assertSame($end, $update->progress->completedAt);
        self::assertEquals([new ReadingCompleted('chapter-1', 'r', $end)], $update->events);

        $again = $update->progress->record($document, 'r', new Position('c', 10), new DateTimeImmutable('@1800000400'), 95);
        self::assertSame([], $again->events);
        self::assertSame($end, $again->progress->completedAt);
        self::assertSame(100, $again->progress->furthestPercent);
    }

    public function testStartingAtTheEndGivesBothEventsInOrder(): void
    {
        $at = new DateTimeImmutable('@1800000000');

        $update = Progress::none()->record($this->document(), 'r', new Position('c', 10), $at);

        self::assertEquals([new ReadingStarted('chapter-1', 'r', $at), new ReadingCompleted('chapter-1', 'r', $at)], $update->events);
        self::assertSame('{"block":"c","offset":10,"quote":"","percent":100,"updated":1800000000,"completed":1800000000}', $update->progress->toString());
    }

    public function testTheCompletionPercentBounds(): void
    {
        $document = $this->document();
        $at = new DateTimeImmutable('@1800000000');

        self::assertTrue(Progress::none()->record($document, 'r', new Position('a'), $at, 1)->progress->isCompleted());
        self::assertFalse(Progress::none()->record($document, 'r', new Position('c', 9), $at)->progress->isCompleted());
        self::assertTrue(Progress::none()->record($document, 'r', new Position('a', 0), $at, 4)->progress->isCompleted(), '4 % reaches 4 %');
        self::assertFalse(Progress::none()->record($document, 'r', new Position('a', 0), $at, 5)->progress->isCompleted());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function refusedCompletionPercents(): iterable
    {
        yield 'zero' => [0];
        yield 'beyond 100' => [101];
    }

    #[DataProvider('refusedCompletionPercents')]
    public function testRefusedCompletionPercents(int $percent): void
    {
        $this->expectException(InvalidProgress::class);
        $this->expectExceptionMessageIsOrContains('A completion percent is from 1 to 100.');

        Progress::none()->record($this->document(), 'r', new Position('a'), new DateTimeImmutable('@1800000000'), $percent);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedReaders(): iterable
    {
        yield 'empty' => [''];
        yield 'starting with a dash' => ['-r'];
        yield '129 characters' => [str_repeat('r', 129)];
    }

    #[DataProvider('refusedReaders')]
    public function testRefusedReaders(string $readerId): void
    {
        $this->expectException(InvalidProgress::class);
        $this->expectExceptionMessageIsOrContains('A reader identifier is 1 to 128 letters, digits, "_", ".", ":" or "-".');

        Progress::none()->record($this->document(), $readerId, new Position('a'), new DateTimeImmutable('@1800000000'));
    }

    public function testAPositionOutsideTheDocumentIsRefused(): void
    {
        $this->expectException(InvalidPosition::class);

        Progress::none()->record($this->document(), 'r', new Position('z'), new DateTimeImmutable('@1800000000'));
    }

    public function testALatePositionCountsForTheFurthestPercentOnly(): void
    {
        $document = $this->document();
        $last = new Position('a', 2);
        $progress = Progress::none()->record($document, 'r', $last, new DateTimeImmutable('@1800000100'))->progress;

        $late = $progress->record($document, 'r', new Position('c', 10), new DateTimeImmutable('@1800000099'));

        self::assertSame($last, $late->progress->position);
        self::assertSame(1800000100, $late->progress->updatedAt?->getTimestamp());
        self::assertSame(100, $late->progress->furthestPercent);
        self::assertSame(1800000099, $late->progress->completedAt?->getTimestamp());

        $sameSecond = new Position('c', 1);
        $now = $progress->record($document, 'r', $sameSecond, new DateTimeImmutable('@1800000100'));
        self::assertSame($sameSecond, $now->progress->position, 'a position of the same second replaces the last one');
    }

    public function testResumeFindsTheLastPositionAgain(): void
    {
        $progress = Progress::fromString('{"block":"gone","offset":3,"quote":"defg","percent":40,"updated":1800000000,"completed":null}');

        $location = $progress->resume($this->document());

        self::assertSame(Anchoring::Moved, $location->anchoring);
        self::assertEquals(new Position('c', 3, 'defg'), $location->position);
    }

    public function testStoredProgressReadsBack(): void
    {
        $stored = '{"block":"p:1","offset":12,"quote":"Où / « là »","percent":42,"updated":1800000000,"completed":1800000500}';
        $progress = Progress::fromString($stored);

        self::assertEquals(new Position('p:1', 12, 'Où / « là »'), $progress->position);
        self::assertSame(42, $progress->furthestPercent);
        self::assertSame(1800000000, $progress->updatedAt?->getTimestamp());
        self::assertSame(1800000500, $progress->completedAt?->getTimestamp());
        self::assertSame($stored, $progress->toString());
        self::assertSame('{"block":null,"offset":0,"quote":"","percent":0,"updated":null,"completed":null}', Progress::fromString(Progress::none()->toString())->toString());
        self::assertFalse(Progress::fromString(Progress::none()->toString())->isStarted());
    }

    public function testTheInstantBounds(): void
    {
        $earliest = Progress::fromString('{"block":"a","offset":0,"quote":"","percent":0,"updated":0,"completed":null}');
        $latest = Progress::fromString('{"block":"a","offset":0,"quote":"","percent":100,"updated":253402300799,"completed":253402300799}');

        self::assertSame(0, $earliest->updatedAt?->getTimestamp());
        self::assertSame(253402300799, $latest->completedAt?->getTimestamp());
    }

    public function testTheLongestStoredText(): void
    {
        $stored = str_pad('{"block":"a","offset":0,"quote":"","percent":1,"updated":1,"completed":null}', Progress::MAX_STORED_LENGTH);

        self::assertSame(1, Progress::fromString($stored)->furthestPercent);
        self::assertSame(1024, Progress::MAX_STORED_LENGTH);

        $this->expectException(InvalidProgress::class);
        $this->expectExceptionMessageIsOrContains('Stored progress is at most 1024 bytes long.');

        Progress::fromString($stored.' ');
    }

    public function testAStoredTextThatIsNotJsonIsRefused(): void
    {
        try {
            Progress::fromString('{"block":{"a":1},"offset":0,"quote":"","percent":0,"updated":null,"completed":null}');
            self::fail('Nested JSON is refused.');
        } catch (InvalidProgress $invalidProgress) {
            self::assertSame('Stored progress is not JSON.', $invalidProgress->getMessage());
            self::assertInstanceOf(JsonException::class, $invalidProgress->getPrevious());
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function damagedTexts(): iterable
    {
        $shape = 'Stored progress is an object of "block", "offset", "quote", "percent", "updated" and "completed", in that order.';
        $types = 'Stored progress holds an offset, a quote or a percent from 0 to 100 of the wrong type.';
        $empty = 'Stored progress without a position holds nothing else.';
        $started = 'Stored progress with a position holds its block identifier and its instant, and a completion only past 0 %.';
        $instant = 'Stored progress holds an instant that is not a Unix time from 1970 to 9999.';

        yield 'not JSON' => ['nope', 'Stored progress is not JSON.'];
        yield 'an array' => ['[]', $shape];
        yield 'a missing key' => ['{"block":null,"offset":0,"quote":"","percent":0,"updated":null}', $shape];
        yield 'keys out of order' => ['{"offset":0,"block":null,"quote":"","percent":0,"updated":null,"completed":null}', $shape];
        yield 'an extra key' => ['{"block":null,"offset":0,"quote":"","percent":0,"updated":null,"completed":null,"x":1}', $shape];
        yield 'an offset of text' => ['{"block":null,"offset":"0","quote":"","percent":0,"updated":null,"completed":null}', $types];
        yield 'a quote of a number' => ['{"block":null,"offset":0,"quote":1,"percent":0,"updated":null,"completed":null}', $types];
        yield 'a percent of text' => ['{"block":null,"offset":0,"quote":"","percent":"0","updated":null,"completed":null}', $types];
        yield 'a negative percent' => ['{"block":"a","offset":0,"quote":"","percent":-1,"updated":1,"completed":null}', $types];
        yield 'a percent beyond 100' => ['{"block":"a","offset":0,"quote":"","percent":101,"updated":1,"completed":null}', $types];
        yield 'an instant of text' => ['{"block":"a","offset":0,"quote":"","percent":0,"updated":"1","completed":null}', $instant];
        yield 'a negative instant' => ['{"block":"a","offset":0,"quote":"","percent":0,"updated":-1,"completed":null}', $instant];
        yield 'an instant beyond 9999' => ['{"block":"a","offset":0,"quote":"","percent":0,"updated":253402300800,"completed":null}', $instant];
        yield 'a completion beyond 9999' => ['{"block":"a","offset":0,"quote":"","percent":5,"updated":1,"completed":253402300800}', $instant];
        yield 'no position but an offset' => ['{"block":null,"offset":1,"quote":"","percent":0,"updated":null,"completed":null}', $empty];
        yield 'no position but a quote' => ['{"block":null,"offset":0,"quote":"a","percent":0,"updated":null,"completed":null}', $empty];
        yield 'no position but a percent' => ['{"block":null,"offset":0,"quote":"","percent":1,"updated":null,"completed":null}', $empty];
        yield 'no position but an instant' => ['{"block":null,"offset":0,"quote":"","percent":0,"updated":1,"completed":null}', $empty];
        yield 'no position but a completion' => ['{"block":null,"offset":0,"quote":"","percent":0,"updated":null,"completed":1}', $empty];
        yield 'a block of a number' => ['{"block":1,"offset":0,"quote":"","percent":0,"updated":1,"completed":null}', $started];
        yield 'a position without its instant' => ['{"block":"a","offset":0,"quote":"","percent":0,"updated":null,"completed":null}', $started];
        yield 'a completion at 0 %' => ['{"block":"a","offset":0,"quote":"","percent":0,"updated":1,"completed":1}', $started];
    }

    #[DataProvider('damagedTexts')]
    public function testDamagedTextsAreRefused(string $stored, string $message): void
    {
        $this->expectException(InvalidProgress::class);
        $this->expectExceptionMessageIsOrContains($message);

        Progress::fromString($stored);
    }

    public function testAStoredPositionOutsideItsBoundsIsRefused(): void
    {
        try {
            Progress::fromString('{"block":"-a","offset":0,"quote":"","percent":0,"updated":1,"completed":null}');
            self::fail('A damaged block identifier is refused.');
        } catch (InvalidProgress $invalidProgress) {
            self::assertSame('Stored progress holds a position outside its bounds.', $invalidProgress->getMessage());
            self::assertInstanceOf(InvalidPosition::class, $invalidProgress->getPrevious());
        }
    }

    public function testACompletionPastZeroReadsBack(): void
    {
        self::assertTrue(Progress::fromString('{"block":"a","offset":0,"quote":"","percent":1,"updated":1,"completed":1}')->isCompleted());
    }

    public function testTheDocumentCountsAsReadOnlyAtTheEndByDefault(): void
    {
        // 99 characters: a weight of 100, so offset 98 is 99 % and offset 99 is 100 %.
        $document = new Document('d', [new Block('a', str_repeat('x', 99))]);
        $at = new DateTimeImmutable('@1800000000');

        $almost = Progress::none()->record($document, 'r', new Position('a', 98), $at);
        self::assertSame(99, $almost->progress->furthestPercent);
        self::assertFalse($almost->progress->isCompleted());

        self::assertTrue($almost->progress->record($document, 'r', new Position('a', 99), $at)->progress->isCompleted());
    }
}
