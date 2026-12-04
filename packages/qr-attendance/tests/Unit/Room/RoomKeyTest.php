<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Tests\Unit\Room;

use Phil\QrAttendance\Exception\InvalidQrAttendance;
use Phil\QrAttendance\Room\RoomKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RoomKey::class)]
final class RoomKeyTest extends TestCase
{
    public function testMacsWithHmacSha256CutTo16Bytes(): void
    {
        $key = RoomKey::of('r1', str_repeat('s', 32));

        self::assertSame('r1', $key->id->value);
        self::assertSame(substr(hash_hmac('sha256', 'message', hash_hkdf('sha256', str_repeat('s', 32), 32, 'phil_qr_attendance.room_code'), true), 0, 16), $key->mac('message'));
    }

    public function testAGeneratedKeyHas32RandomBytes(): void
    {
        $key = RoomKey::generate('r1');

        self::assertSame(43, \strlen($key->toBase64()));
        self::assertNotSame($key->toBase64(), RoomKey::generate('r1')->toBase64());
    }

    public function testAKeyTravelsInBase64(): void
    {
        $key = RoomKey::generate('r1');
        $copy = RoomKey::fromBase64('r2', $key->toBase64());

        self::assertSame('r2', $copy->id->value);
        self::assertSame($key->mac('m'), $copy->mac('m'));
    }

    public function testKeeps32To64Bytes(): void
    {
        self::assertSame(86, \strlen(RoomKey::of('r1', str_repeat('s', 64))->toBase64()));
        self::assertSame(43, \strlen(RoomKey::of('r1', str_repeat('s', 32))->toBase64()));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function wrongLengths(): iterable
    {
        yield '31 bytes' => [31];
        yield '65 bytes' => [65];
    }

    #[DataProvider('wrongLengths')]
    public function testRefusesASecretOfTheWrongLength(int $length): void
    {
        $this->expectException(InvalidQrAttendance::class);
        $this->expectExceptionMessageIs('A room key is 32 to 64 bytes.');

        RoomKey::of('r1', str_repeat('s', $length));
    }

    public function testRefusesASecretNotInBase64(): void
    {
        $this->expectException(InvalidQrAttendance::class);
        $this->expectExceptionMessageIs('A room key is written in URL-safe base64 without padding.');

        RoomKey::fromBase64('r1', 'not base64!');
    }

    public function testTheSecretStaysOutOfADump(): void
    {
        $key = RoomKey::generate('r1');

        self::assertSame(['id' => 'r1'], $key->__debugInfo());
        self::assertStringNotContainsString($key->toBase64(), print_r($key, true));
    }
}
