# Room codes

In a class, a workshop or a training session, nobody holds the door. The room's screen shows a QR code instead, which
changes every few seconds; each attendee scans it with their own phone, signed in to the application, and their
presence is recorded at the checkpoint of the session, in the same ledger as a scan at the door.

## The code shown

`RoomCodes` writes the code of a checkpoint for the current window of time:

```php
use Phil\Checkin\CheckpointId;
use Phil\QrAttendance\Room\RoomCodes;
use Phil\QrAttendance\Room\RoomKey;

$rooms = new RoomCodes([RoomKey::fromBase64('r2026', $_SERVER['ROOM_CODE_KEY'])], $clock);
$shown = $rooms->current(CheckpointId::of('session.42'));

$shown->value;       // R1~r2026~session.42~59427560~kc9KNVd3unwGRjM5PwKylg
$shown->refreshAt;   // when the screen draws the next code
```

The code is `R1~<key>~<checkpoint>~<window>~<mac>`: the key's name, the checkpoint, the number of whole windows since
1970, and the first 16 bytes of an HMAC-SHA256 in URL-safe base64 without padding. The MAC covers
`phil/qr-attendance room v1`, the key's name, the checkpoint and the window, separated by NUL bytes, under a key
derived from the room secret by HKDF-SHA256 with the label `phil_qr_attendance.room_code`. A code is 120 bytes at
most, which a QR code of version 7 carries at error correction M; the application usually puts it in a link to its
scanning page.

The screen asks for the next code at `refreshAt`, for example with a Stimulus controller that reloads a Turbo frame:
the code is written on the server, the room key never reaches the screen.

| Setting | Default | Range | Meaning |
|---|---|---|---|
| `windowSeconds` | 30 | 5 to 300 | How long a code is shown |
| `graceWindows` | 1 | 0 to 4 | How many windows after its own a code is still read |

With the defaults, a code is read for 30 to 60 seconds after it appears: long enough for a slow phone, too short for a
photo sent to someone at home to be of use.

## The attendee's scan

`RoomAttendance` reads the scanned text and records the attendee's presence:

```php
use Phil\Checkin\Credential;
use Phil\Checkin\DeviceId;
use Phil\QrAttendance\Room\RoomAttendance;

$attendance = new RoomAttendance($rooms, $ledger, $clock);
$scan = $attendance->attend(
    $request->query->getString('code'),
    Credential::of('session.42:member-7', checkpoints: [CheckpointId::of('session.42')]),
    DeviceId::of('member-7'),
);

$scan->status;        // RoomCodeStatus::Valid, Expired or Invalid
$scan->isAdmitted();  // recorded as present, now or by this same scan sent before
$scan->result;        // the check-in desk's ScanResult when the code is valid
```

The credential is the application's own for this person and this session: a registration, an enrolment. The desk
decides on it as at the door — a credential that does not open the code's checkpoint is refused as
`ScanOutcome::WrongCheckpoint`, a registration not yet open as `NotYetValid`, a second scan as `AlreadyAdmitted` — and
records the check-in. Give an `AdmissionPolicy` with `earlySeconds` to let attendees in before the session starts.
Attendance is counted by credential: give each session its own registration credential, or a door scan earlier in the
day counts as the session's entry.

A scan sent again under the same `ScanId` is answered with its first decision, as the desk does for the door. An
expired or invalid code records nothing.

## What a room code proves

A valid scan proves that the signed-in attendee read a code shown in the room within the last minute; it does not
prove that they are in the room. Someone in the room can send the code to someone outside within its window. When that
matters, combine it with what the application already knows — the session's roster, a staff member who counts heads —
rather than locating the phone, which is intrusive and can be faked.

## Key rotation

The first key of the list writes the codes; every key of the list reads them. To replace the room key, put the new one
first and keep the old one for one window:

```php
$rooms = new RoomCodes([$room2027, $room2026], $clock);
```

The list holds 1 to 16 keys, each name once.

## Clocks

The server that shows the code and the server that reads it share the window by their clocks. A code for a window
still to come is invalid: keep the servers on NTP, or let one server do both.
