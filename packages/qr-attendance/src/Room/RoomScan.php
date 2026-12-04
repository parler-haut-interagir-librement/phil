<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Room;

use Phil\Checkin\CheckpointId;
use Phil\Checkin\ScanOutcome;
use Phil\Checkin\ScanResult;

/**
 * What an attendee's scan of a room code gave: the status of the code and, when it is valid, the checkpoint and the
 * check-in desk's answer, recorded in the ledger like a scan at the door.
 */
final readonly class RoomScan
{
    private function __construct(
        public RoomCodeStatus $status,
        public ?CheckpointId $checkpoint,
        public ?ScanResult $result,
    ) {
    }

    /**
     * A code expired or invalid: nothing is recorded.
     */
    public static function refused(RoomCodeStatus $status): self
    {
        return new self($status, null, null);
    }

    public static function scanned(CheckpointId $checkpoint, ScanResult $result): self
    {
        return new self(RoomCodeStatus::Valid, $checkpoint, $result);
    }

    /**
     * Whether the attendee is recorded as present: admitted now, or by this same scan sent before.
     */
    public function isAdmitted(): bool
    {
        return ScanOutcome::Admitted === $this->result?->outcome;
    }
}
