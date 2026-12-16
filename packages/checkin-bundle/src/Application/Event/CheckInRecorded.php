<?php

declare(strict_types=1);

namespace Phil\CheckinBundle\Application\Event;

use Phil\Checkin\CheckIn;
use Phil\Checkin\CheckpointId;
use Phil\Checkin\DeviceId;
use Phil\Checkin\Direction;
use Phil\Checkin\ScanId;
use Phil\Checkin\ScanOutcome;

/**
 * A scan the endpoints recorded: one decided online, or one of a journal synchronised — refusals included, replays and
 * duplicates not. It carries identifiers only, never a code nor a label: a listener that hands out a badge, counts
 * attendance or rewards it reads the rest from its own records.
 */
final readonly class CheckInRecorded
{
    /**
     * @param bool $conflict whether the server decided otherwise than the device that scanned offline
     */
    public function __construct(
        public ScanId $id,
        public string $credentialId,
        public CheckpointId $checkpoint,
        public DeviceId $device,
        public Direction $direction,
        public ScanOutcome $outcome,
        public bool $offline = false,
        public bool $conflict = false,
    ) {
    }

    public static function online(CheckIn $checkIn): self
    {
        return new self($checkIn->id, $checkIn->credentialId, $checkIn->checkpoint, $checkIn->device, $checkIn->direction, $checkIn->outcome);
    }

    /**
     * A scan of a journal as the synchronisation wrote it, never as the device sent it: a journal may repeat an
     * identifier for another scan, which is not recorded.
     */
    public static function synchronised(CheckIn $checkIn): self
    {
        return new self($checkIn->id, $checkIn->credentialId, $checkIn->checkpoint, $checkIn->device, $checkIn->direction, $checkIn->outcome, $checkIn->offline, $checkIn->conflict instanceof ScanOutcome);
    }

    /**
     * Whether the holder went in or out: an admission or a check-out, not a refusal.
     */
    public function changesAttendance(): bool
    {
        return $this->outcome->changesAttendance();
    }
}
