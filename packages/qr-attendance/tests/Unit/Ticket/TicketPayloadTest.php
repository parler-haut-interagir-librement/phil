<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Tests\Unit\Ticket;

use DateTimeImmutable;
use Phil\Checkin\CheckpointId;
use Phil\Checkin\Credential;
use Phil\QrAttendance\Exception\InvalidQrAttendance;
use Phil\QrAttendance\Ticket\TicketPayload;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TicketPayload::class)]
final class TicketPayloadTest extends TestCase
{
    public function testWritesTheDocumentedBytes(): void
    {
        $credential = Credential::of(
            'R-7',
            'Élise',
            [CheckpointId::of('room-a'), CheckpointId::of('s:2')],
            new DateTimeImmutable('@1000'),
            new DateTimeImmutable('@2000'),
            3,
        );

        self::assertSame(
            "\x01\x03R-7\x02\x06room-a\x03s:2".pack('J', 1000).pack('J', 2000).pack('N', 3),
            TicketPayload::encode($credential),
        );
    }

    public function testWritesNoneAsZero(): void
    {
        self::assertSame("\x01\x01A\x00".str_repeat("\0", 20), TicketPayload::encode(Credential::of('A', maxEntries: null)));
    }

    public function testReadsBackWhatItWritesButTheLabel(): void
    {
        $credential = Credential::of(
            str_repeat('x', 128),
            'Élise',
            array_map(static fn (int $i): CheckpointId => CheckpointId::of(str_repeat('c', 63).\chr(65 + $i)), range(0, 15)),
            new DateTimeImmutable('2026-12-01T09:00:00Z'),
            new DateTimeImmutable('9999-12-31T23:59:59Z'),
            1_000_000,
        );

        $read = TicketPayload::decode(TicketPayload::encode($credential));

        self::assertInstanceOf(Credential::class, $read);
        self::assertSame($credential->id, $read->id);
        self::assertNull($read->label);
        self::assertEquals($credential->checkpoints, $read->checkpoints);
        self::assertSame('2026-12-01T09:00:00+00:00', $read->validFrom?->format(\DATE_ATOM));
        self::assertSame('9999-12-31T23:59:59+00:00', $read->validUntil?->format(\DATE_ATOM));
        self::assertSame(1_000_000, $read->maxEntries);
    }

    public function testReadsNoneBack(): void
    {
        $read = TicketPayload::decode(TicketPayload::encode(Credential::of('A', maxEntries: null)));

        self::assertInstanceOf(Credential::class, $read);
        self::assertSame([], $read->checkpoints);
        self::assertNull($read->validFrom);
        self::assertNull($read->validUntil);
        self::assertNull($read->maxEntries);
    }

    public function testReadsTheFirstSecondAfter1970(): void
    {
        $read = TicketPayload::decode(TicketPayload::encode(Credential::of('A', validFrom: new DateTimeImmutable('@1'))));

        self::assertSame(1, $read?->validFrom?->getTimestamp());
        self::assertSame('UTC', $read->validFrom->getTimezone()->getName());
    }

    public function testRefusesSeventeenCheckpoints(): void
    {
        $this->expectException(InvalidQrAttendance::class);
        $this->expectExceptionMessageIs('A signed ticket opens at most 16 checkpoints.');

        TicketPayload::encode(Credential::of('A', checkpoints: array_map(static fn (int $i): CheckpointId => CheckpointId::of('c'.$i), range(1, 17))));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function instantsOutOfRange(): iterable
    {
        yield 'the epoch' => ['@0'];
        yield 'before the epoch' => ['@-1'];
        yield 'after 9999' => ['@253402300800'];
    }

    #[DataProvider('instantsOutOfRange')]
    public function testRefusesAnOpeningOutOfRange(string $instant): void
    {
        $this->expectException(InvalidQrAttendance::class);
        $this->expectExceptionMessageIs('A signed ticket opens and closes after 1970-01-01T00:00:00Z and by 9999-12-31T23:59:59Z.');

        TicketPayload::encode(Credential::of('A', validFrom: new DateTimeImmutable($instant)));
    }

    public function testRefusesAClosingOutOfRange(): void
    {
        $this->expectException(InvalidQrAttendance::class);

        TicketPayload::encode(Credential::of('A', validUntil: new DateTimeImmutable('@0')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadable(): iterable
    {
        $tail = str_repeat("\0", 20);

        yield 'empty' => [''];
        yield 'a version byte alone' => ["\x01"];
        yield 'another version' => ["\x02\x01A\x00".$tail];
        yield 'an empty identifier' => ["\x01\x00\x00".$tail];
        yield 'an identifier cut short' => ["\x01\x05AB"];
        yield 'no checkpoint count' => ["\x01\x01A"];
        yield 'seventeen checkpoints' => ["\x01\x01A\x11".str_repeat("\x01c", 17).$tail];
        yield 'a checkpoint cut short' => ["\x01\x01A\x01\x05ab"];
        yield 'a checkpoint missing' => ["\x01\x01A\x02\x01c".$tail];
        yield 'the last checkpoint missing at the very end' => ["\x01\x01A\x02\x01c"];
        yield 'a checkpoint one byte short' => ["\x01\x01A\x01\x03ab".$tail];
        yield 'an identifier one byte short' => ["\x01\x15".str_repeat('A', 20)."\x00".str_repeat("\0", 1)];
        yield 'an empty checkpoint' => ["\x01\x01A\x01\x00".$tail];
        yield 'numbers cut short' => ["\x01\x01A\x00".str_repeat("\0", 19)];
        yield 'a byte after the numbers' => ["\x01\x01A\x00".$tail."\0"];
        yield 'an identifier with a space' => ["\x01\x03A B\x00".$tail];
        yield 'an invalid checkpoint' => ["\x01\x01A\x01\x01/".$tail];
        yield 'a closing before the opening' => ["\x01\x01A\x00".pack('JJN', 2000, 1000, 0)];
        yield 'too many entries' => ["\x01\x01A\x00".pack('JJN', 0, 0, 1_000_001)];
        yield 'an opening after 9999' => ["\x01\x01A\x00".pack('JJN', 253_402_300_800, 0, 0)];
        yield 'a closing after 9999' => ["\x01\x01A\x00".pack('JJN', 0, 253_402_300_800, 0)];
        yield 'a negative opening' => ["\x01\x01A\x00".str_repeat("\xFF", 8).pack('JN', 0, 0)];
    }

    #[DataProvider('unreadable')]
    public function testReadsNothingFromBytesThatAreNotAPayload(string $bytes): void
    {
        self::assertNull(TicketPayload::decode($bytes));
    }

    public function testReadsTheLastInstant(): void
    {
        $read = TicketPayload::decode("\x01\x01A\x00".pack('JJN', 0, 253_402_300_799, 0));

        self::assertSame(253_402_300_799, $read?->validUntil?->getTimestamp());
    }
}
