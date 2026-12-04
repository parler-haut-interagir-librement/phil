<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Room;

use DateTimeImmutable;
use Phil\Checkin\CheckpointId;

/**
 * The code shown in a room for one window of time: its text, to draw as a QR code or a link, the checkpoint it stands
 * for, and when the screen should draw the next one.
 */
final readonly class RoomCode
{
    public function __construct(
        public string $value,
        public CheckpointId $checkpoint,
        public int $window,
        public DateTimeImmutable $refreshAt,
    ) {
    }
}
