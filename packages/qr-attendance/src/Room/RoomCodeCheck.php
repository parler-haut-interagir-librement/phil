<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Room;

use Phil\Checkin\CheckpointId;

/**
 * What reading a room code found: its status, and the checkpoint it stands for when it is valid.
 */
final readonly class RoomCodeCheck
{
    private function __construct(
        public RoomCodeStatus $status,
        public ?CheckpointId $checkpoint,
    ) {
    }

    public static function valid(CheckpointId $checkpoint): self
    {
        return new self(RoomCodeStatus::Valid, $checkpoint);
    }

    public static function expired(): self
    {
        return new self(RoomCodeStatus::Expired, null);
    }

    public static function invalid(): self
    {
        return new self(RoomCodeStatus::Invalid, null);
    }
}
