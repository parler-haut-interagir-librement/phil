<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Room;

use Phil\Checkin\AdmissionPolicy;
use Phil\Checkin\CheckInDesk;
use Phil\Checkin\CheckpointId;
use Phil\Checkin\Contract\CheckInLedger;
use Phil\Checkin\Credential;
use Phil\Checkin\CredentialCode;
use Phil\Checkin\DeviceId;
use Phil\Checkin\Direction;
use Phil\Checkin\Exception\LedgerContention;
use Phil\Checkin\ScanId;
use Psr\Clock\ClockInterface;

/**
 * Records the presence of an attendee who scanned the code shown in the room: the code is read by {@see RoomCodes},
 * and when it is valid the attendee's credential — the application's own for this person and this session, since the
 * attendee is signed in — goes through the check-in desk at the code's checkpoint, decided by the same admission policy
 * and recorded in the same ledger as a scan at the door.
 *
 * Scanning again under the same scan identifier replays the first answer. The service keeps nothing between scans: it
 * is safe to share across the requests of a long-running worker.
 */
final readonly class RoomAttendance
{
    public function __construct(
        private RoomCodes $codes,
        private CheckInLedger $ledger,
        private ClockInterface $clock,
        private AdmissionPolicy $policy = new AdmissionPolicy(),
    ) {
    }

    /**
     * @param string     $scanned    the text the attendee's phone read
     * @param Credential $credential the attendee's credential for the session
     * @param DeviceId   $device     what the application names the attendee's device by
     *
     * @throws LedgerContention when every attempt of the desk met another scan of the credential recorded first
     */
    public function attend(string $scanned, Credential $credential, DeviceId $device, ?ScanId $id = null): RoomScan
    {
        $check = $this->codes->verify($scanned);
        if (!$check->checkpoint instanceof CheckpointId) {
            return RoomScan::refused($check->status);
        }

        $desk = new CheckInDesk(new OneCredential($credential), $this->ledger, $this->clock, $this->policy);

        return RoomScan::scanned($check->checkpoint, $desk->scan(CredentialCode::of($credential->id), $check->checkpoint, $device, Direction::In, $id));
    }
}
