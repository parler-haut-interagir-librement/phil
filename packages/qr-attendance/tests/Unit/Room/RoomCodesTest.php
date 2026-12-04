<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Tests\Unit\Room;

use ArrayIterator;
use Phil\Checkin\CheckpointId;
use Phil\QrAttendance\Base64Url;
use Phil\QrAttendance\Exception\InvalidQrAttendance;
use Phil\QrAttendance\Room\RoomCode;
use Phil\QrAttendance\Room\RoomCodeCheck;
use Phil\QrAttendance\Room\RoomCodes;
use Phil\QrAttendance\Room\RoomCodeStatus;
use Phil\QrAttendance\Room\RoomKey;
use Phil\QrAttendance\Tests\Unit\Fixture\FrozenClock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RoomCodes::class)]
#[CoversClass(RoomCode::class)]
#[CoversClass(RoomCodeCheck::class)]
#[CoversClass(RoomCodeStatus::class)]
final class RoomCodesTest extends TestCase
{
    private FrozenClock $clock;

    private RoomKey $key;

    private RoomCodes $codes;

    private CheckpointId $room;

    protected function setUp(): void
    {
        $this->clock = new FrozenClock();
        $this->clock->at(3_000_015);

        $this->key = RoomKey::of('r1', str_repeat('s', 32));
        $this->codes = new RoomCodes([$this->key], $this->clock);
        $this->room = CheckpointId::of('session.42');
    }

    public function testWritesTheDocumentedCode(): void
    {
        $code = $this->codes->current($this->room);
        $mac = Base64Url::encode(substr(hash_hmac('sha256', "phil/qr-attendance room v1\0r1\0session.42\0".'100000', hash_hkdf('sha256', str_repeat('s', 32), 32, 'phil_qr_attendance.room_code'), true), 0, 16));

        self::assertSame('R1~r1~session.42~100000~'.$mac, $code->value);
        self::assertSame(100_000, $code->window);
        self::assertSame($this->room, $code->checkpoint);
        self::assertSame('1970-02-04T17:20:30+00:00', $code->refreshAt->format(\DATE_ATOM));
        self::assertSame(3_000_030, $code->refreshAt->getTimestamp());
    }

    public function testReadsTheCodeOfTheCurrentWindow(): void
    {
        $check = $this->codes->verify($this->codes->current($this->room)->value);

        self::assertSame(RoomCodeStatus::Valid, $check->status);
        self::assertEquals($this->room, $check->checkpoint);
    }

    public function testReadsACodeDuringItsGraceWindowThenCallsItExpired(): void
    {
        $value = $this->codes->current($this->room)->value;

        $this->clock->at(3_000_059);
        self::assertSame(RoomCodeStatus::Valid, $this->codes->verify($value)->status);

        $this->clock->at(3_000_060);
        $check = $this->codes->verify($value);
        self::assertSame(RoomCodeStatus::Expired, $check->status);
        self::assertNull($check->checkpoint);
    }

    public function testWithoutGraceACodeExpiresWithItsWindow(): void
    {
        $codes = new RoomCodes([$this->key], $this->clock, graceWindows: 0);
        $value = $codes->current($this->room)->value;

        $this->clock->at(3_000_029);
        self::assertSame(RoomCodeStatus::Valid, $codes->verify($value)->status);
        $this->clock->at(3_000_030);
        self::assertSame(RoomCodeStatus::Expired, $codes->verify($value)->status);
    }

    public function testTheWindowFollowsItsLength(): void
    {
        $codes = new RoomCodes([$this->key], $this->clock, windowSeconds: 5, graceWindows: 4);
        $code = $codes->current($this->room);

        self::assertSame(600_003, $code->window);
        self::assertSame(3_000_020, $code->refreshAt->getTimestamp());
        $this->clock->at(3_000_039);
        self::assertSame(RoomCodeStatus::Valid, $codes->verify($code->value)->status);
        $this->clock->at(3_000_040);
        self::assertSame(RoomCodeStatus::Expired, $codes->verify($code->value)->status);
    }

    public function testACodeForAWindowStillToComeIsInvalid(): void
    {
        $value = $this->codes->current($this->room)->value;
        $this->clock->at(3_000_000 - 1);

        self::assertSame(RoomCodeStatus::Invalid, $this->codes->verify($value)->status);
    }

    public function testAReplacedKeyStillReadsItsCodes(): void
    {
        $old = $this->codes->current($this->room)->value;
        $next = new RoomCodes([RoomKey::of('r2', str_repeat('t', 32)), $this->key], $this->clock);

        self::assertStringStartsWith('R1~r2~', $next->current($this->room)->value);
        self::assertSame(RoomCodeStatus::Valid, $next->verify($old)->status);
        self::assertSame(RoomCodeStatus::Invalid, new RoomCodes([RoomKey::of('r2', str_repeat('t', 32))], $this->clock)->verify($old)->status);
    }

    /**
     * @return iterable<string, array{callable(string): string}>
     */
    public static function alterations(): iterable
    {
        yield 'another prefix' => [static fn (string $code): string => 'R2'.substr($code, 2)];
        yield 'a part more' => [static fn (string $code): string => $code.'~x'];
        yield 'a part less' => [static fn (string $code): string => substr($code, 0, (int) strrpos($code, '~'))];
        yield 'another key name' => [static fn (string $code): string => 'R1~r9'.substr($code, 5)];
        yield 'another checkpoint' => [static fn (string $code): string => str_replace('session.42', 'session.43', $code)];
        yield 'an invalid checkpoint' => [static fn (string $code): string => str_replace('session.42', 'session/42', $code)];
        yield 'another window' => [static fn (string $code): string => str_replace('~100000~', '~99999~', $code)];
        yield 'a window with a leading zero' => [static fn (string $code): string => str_replace('~100000~', '~0100000~', $code)];
        yield 'a window with a sign' => [static fn (string $code): string => str_replace('~100000~', '~+100000~', $code)];
        yield 'a window with a line feed' => [static fn (string $code): string => str_replace('~100000~', "~100000\n~", $code)];
        yield 'another MAC' => [static fn (string $code): string => substr($code, 0, -1).(str_ends_with($code, 'A') ? 'B' : 'A')];
        yield 'a MAC cut short' => [static fn (string $code): string => substr($code, 0, -1)];
        yield 'too long' => [static fn (string $code): string => $code.str_repeat('A', 121 - \strlen($code))];
    }

    /**
     * @param callable(string): string $alter
     */
    #[DataProvider('alterations')]
    public function testAnAlteredCodeIsInvalid(callable $alter): void
    {
        $check = $this->codes->verify($alter($this->codes->current($this->room)->value));

        self::assertSame(RoomCodeStatus::Invalid, $check->status);
        self::assertNull($check->checkpoint);
    }

    public function testReadsTheWindowZero(): void
    {
        $this->clock->at(0);
        $code = $this->codes->current($this->room);

        self::assertSame(0, $code->window);
        self::assertStringContainsString('~0~', $code->value);
        self::assertSame(RoomCodeStatus::Valid, $this->codes->verify($code->value)->status);
    }

    public function testReadsTheLongestCode(): void
    {
        $this->clock->at(299_999_999_999_999);
        $room = CheckpointId::of(str_repeat('c', 64));
        $codes = new RoomCodes([RoomKey::of(str_repeat('k', 16), str_repeat('s', 32))], $this->clock, windowSeconds: 300);
        $code = $codes->current($room);

        self::assertSame(120, \strlen($code->value));
        self::assertSame(RoomCodeStatus::Valid, $codes->verify($code->value)->status);
        self::assertSame(RoomCodeStatus::Invalid, $codes->verify($code->value.'A')->status);
    }

    public function testNothingElseIsARoomCode(): void
    {
        self::assertSame(RoomCodeStatus::Invalid, $this->codes->verify('')->status);
        self::assertSame(RoomCodeStatus::Invalid, $this->codes->verify('TICKET-1')->status);
        self::assertSame(RoomCodeStatus::Invalid, $this->codes->verify('R1~')->status);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function settingsOutOfRange(): iterable
    {
        yield 'a window of 4 seconds' => [4, 1];
        yield 'a window of 301 seconds' => [301, 1];
        yield 'a negative grace' => [30, -1];
        yield 'five grace windows' => [30, 5];
    }

    #[DataProvider('settingsOutOfRange')]
    public function testRefusesSettingsOutOfRange(int $windowSeconds, int $graceWindows): void
    {
        $this->expectException(InvalidQrAttendance::class);

        new RoomCodes([$this->key], $this->clock, $windowSeconds, $graceWindows);
    }

    public function testKeepsTheSettingsAtTheirBounds(): void
    {
        $short = new RoomCodes([$this->key], $this->clock, 5, 0);
        $long = new RoomCodes([$this->key], $this->clock, 300, 4);

        self::assertSame([5, 0, 300, 4], [$short->windowSeconds, $short->graceWindows, $long->windowSeconds, $long->graceWindows]);
    }

    public function testSaysWhichSettingIsOutOfRange(): void
    {
        try {
            new RoomCodes([$this->key], $this->clock, 4);
            self::fail('A window of 4 seconds was taken.');
        } catch (InvalidQrAttendance $invalidQrAttendance) {
            self::assertSame('A room code is shown 5 to 300 seconds.', $invalidQrAttendance->getMessage());
        }

        $this->expectExceptionMessageIs('A room code is read 0 to 4 windows after its own.');
        new RoomCodes([$this->key], $this->clock, 30, 5);
    }

    public function testRefusesNoKey(): void
    {
        $this->expectException(InvalidQrAttendance::class);
        $this->expectExceptionMessageIs('Room codes need 1 to 16 room keys.');

        new RoomCodes([], $this->clock);
    }

    public function testHoldsSixteenKeysButNotSeventeen(): void
    {
        $keys = array_map(static fn (int $i): RoomKey => RoomKey::of('r'.$i, str_repeat('s', 32)), range(1, 17));
        new RoomCodes(\array_slice($keys, 0, 16), $this->clock);

        $this->expectException(InvalidQrAttendance::class);
        $this->expectExceptionMessageIs('Room codes need 1 to 16 room keys.');

        new RoomCodes($keys, $this->clock);
    }

    public function testRefusesAKeyNameGivenTwice(): void
    {
        $this->expectException(InvalidQrAttendance::class);
        $this->expectExceptionMessageIs('The room key "r1" is given twice.');

        new RoomCodes([$this->key, RoomKey::of('r1', str_repeat('t', 32))], $this->clock);
    }

    public function testTheFirstKeyOfAnIteratorWrites(): void
    {
        $codes = new RoomCodes(new ArrayIterator([RoomKey::of('r2', str_repeat('t', 32)), $this->key]), $this->clock);

        self::assertStringStartsWith('R1~r2~', $codes->current($this->room)->value);
    }
}
