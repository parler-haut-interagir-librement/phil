<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Room;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Checkin\CheckpointId;
use Phil\Checkin\Exception\InvalidCheckin;
use Phil\QrAttendance\Base64Url;
use Phil\QrAttendance\Exception\InvalidQrAttendance;
use Psr\Clock\ClockInterface;

/**
 * The rotating code shown in a room where nobody holds the door: the attendees scan it with their own phone, and the
 * application records their presence at the checkpoint it stands for. The code changes every window — 30 seconds by
 * default — and is read during its window and the grace windows after it, so that a photo of the screen sent to someone
 * absent stops working within a minute.
 *
 * A code is `R1~<key>~<checkpoint>~<window>~<mac>`: the window is the number of whole windows since 1970, and the MAC
 * the first 16 bytes of an HMAC-SHA256 under the room key, in URL-safe base64 without padding. The first key of the
 * list writes the codes; every key of the list reads them, so that a key is replaced without a gap.
 *
 * Writing and reading keep nothing between calls: the service is safe to share across the requests of a long-running
 * worker.
 */
final readonly class RoomCodes
{
    public const string PREFIX = 'R1~';

    public const int MIN_WINDOW_SECONDS = 5;

    public const int MAX_WINDOW_SECONDS = 300;

    public const int MAX_GRACE_WINDOWS = 4;

    public const int MAX_KEYS = 16;

    /**
     * The longest code the service writes: 3 + 16 + 1 + 64 + 1 + 12 + 1 + 22 bytes; anything longer is refused unread.
     */
    public const int MAX_LENGTH = 120;

    private const string WINDOW_PATTERN = '/^(?:0|[1-9][0-9]{0,11})$/D';

    private RoomKey $writer;

    /**
     * @var array<string, RoomKey>
     */
    private array $keys;

    /**
     * @param iterable<RoomKey> $keys          the first writes the codes, every one reads them; 1 to 16, each name once
     * @param int               $windowSeconds how long a code is shown, 5 to 300 seconds
     * @param int               $graceWindows  how many windows after its own a code is still read, 0 to 4
     *
     * @throws InvalidQrAttendance
     */
    public function __construct(
        iterable $keys,
        private ClockInterface $clock,
        public int $windowSeconds = 30,
        public int $graceWindows = 1,
    ) {
        if ($windowSeconds < self::MIN_WINDOW_SECONDS || $windowSeconds > self::MAX_WINDOW_SECONDS) {
            throw InvalidQrAttendance::because(\sprintf('A room code is shown %d to %d seconds.', self::MIN_WINDOW_SECONDS, self::MAX_WINDOW_SECONDS));
        }

        if ($graceWindows < 0 || $graceWindows > self::MAX_GRACE_WINDOWS) {
            throw InvalidQrAttendance::because(\sprintf('A room code is read 0 to %d windows after its own.', self::MAX_GRACE_WINDOWS));
        }

        $byId = [];
        foreach ($keys as $key) {
            if (isset($byId[$key->id->value])) {
                throw InvalidQrAttendance::because(\sprintf('The room key "%s" is given twice.', $key->id->value));
            }
            $byId[$key->id->value] = $key;
        }

        $writer = reset($byId);
        if (false === $writer || \count($byId) > self::MAX_KEYS) {
            throw InvalidQrAttendance::because(\sprintf('Room codes need 1 to %d room keys.', self::MAX_KEYS));
        }

        $this->writer = $writer;
        $this->keys = $byId;
    }

    /**
     * The code to show at a checkpoint now.
     */
    public function current(CheckpointId $checkpoint): RoomCode
    {
        $window = $this->window();
        $value = self::PREFIX.$this->writer->id->value.'~'.$checkpoint->value.'~'.$window.'~'.Base64Url::encode($this->writer->mac($this->message($this->writer->id->value, $checkpoint->value, $window)));

        return new RoomCode($value, $checkpoint, $window, new DateTimeImmutable('@'.(($window + 1) * $this->windowSeconds))->setTimezone(new DateTimeZone('UTC')));
    }

    /**
     * What a scanned text is: a valid room code and its checkpoint, an expired one, or anything else. The MAC is
     * checked in constant time before the window is looked at, so that an expired code tells nothing to someone who
     * does not hold the key.
     */
    public function verify(string $scanned): RoomCodeCheck
    {
        if (\strlen($scanned) > self::MAX_LENGTH || !str_starts_with($scanned, self::PREFIX)) {
            return RoomCodeCheck::invalid();
        }

        $parts = explode('~', substr($scanned, \strlen(self::PREFIX)));
        if (4 !== \count($parts)) {
            return RoomCodeCheck::invalid();
        }

        [$keyId, $checkpointId, $window, $mac] = $parts;
        $key = $this->keys[$keyId] ?? null;
        if (!$key instanceof RoomKey || 1 !== preg_match(self::WINDOW_PATTERN, $window)) {
            return RoomCodeCheck::invalid();
        }

        $number = (int) $window;

        try {
            $checkpoint = CheckpointId::of($checkpointId);
        } catch (InvalidCheckin) {
            return RoomCodeCheck::invalid();
        }

        if (!hash_equals(Base64Url::encode($key->mac($this->message($keyId, $checkpoint->value, $number))), $mac)) {
            return RoomCodeCheck::invalid();
        }

        $current = $this->window();
        if ($number > $current) {
            return RoomCodeCheck::invalid();
        }

        return $number < $current - $this->graceWindows ? RoomCodeCheck::expired() : RoomCodeCheck::valid($checkpoint);
    }

    private function window(): int
    {
        return intdiv($this->clock->now()->getTimestamp(), $this->windowSeconds);
    }

    /**
     * What the MAC covers: the purpose and version of the code, the key's name, the checkpoint and the window.
     */
    private function message(string $keyId, string $checkpoint, int $window): string
    {
        return "phil/qr-attendance room v1\0".$keyId."\0".$checkpoint."\0".$window;
    }
}
