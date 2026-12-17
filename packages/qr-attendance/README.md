# phil/qr-attendance

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/qr-attendance/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/qr-attendance)

**Take attendance by QR code with no list on the devices: Ed25519-signed tickets checked offline, and a rotating code
shown in the room that attendees scan.**

phil/qr-attendance is a plain PHP library on phil/checkin. It adds two ways to
take attendance by QR code to the check-in desk, recorded in the same ledger and decided by the same admission policy
as any other scan:

- **signed tickets**: a ticket's QR code carries its credential — identifier, checkpoints, opening and closing,
  entries allowed — signed with Ed25519. A device that holds the public key admits it offline from the moment it is
  issued, without a manifest entry, and without a single name on the device: the label stays on the server. A
  revocation list refuses a ticket refunded or reported stolen before it closes;
- **room codes**: a code shown on the screen of a room where nobody holds the door — a class, a workshop, a training
  session. It changes every 30 seconds and is read for one window more, so a photo of the screen sent to someone absent
  stops working within a minute. The attendee scans it with their own phone, signed in to the application, and their
  presence is recorded at the checkpoint the code stands for.

Every service keeps nothing between calls and is safe in a long-running worker. Codes are bounded in length and
checked in constant time; signatures and MACs cover the purpose and version of the code, so a key made for one use
never signs for another.

## Status

| Part | State |
|---|---|
| `Ticket\SigningKey`, `Ticket\VerifyingKey`, `Ticket\SignedTicketIssuer`, `Ticket\SignedTicketResolver` | Implemented, tested and fuzzed |
| `Ticket\RevocationList` | Implemented and tested |
| `Room\RoomKey`, `Room\RoomCodes`, `Room\RoomAttendance` | Implemented, tested and fuzzed |
| The check of a signed ticket in the offline script of the check-in desk, in the browser | Not part of the package |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Signed tickets](doc/signed-tickets.md) | Keys, the code of a ticket, the resolver at the desk, revocation, key rotation. |
| [Room codes](doc/room-codes.md) | The rotating code of a room, its windows, and the attendee's scan recorded. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests, its fuzz targets and its benchmark. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/qr-attendance
```

```php
use Phil\Checkin\CheckInDesk;
use Phil\Checkin\CheckpointId;
use Phil\Checkin\Credential;
use Phil\Checkin\CredentialResolvers;
use Phil\Checkin\DeviceId;
use Phil\QrAttendance\Room\RoomAttendance;
use Phil\QrAttendance\Room\RoomCodes;
use Phil\QrAttendance\Room\RoomKey;
use Phil\QrAttendance\Ticket\SignedTicketIssuer;
use Phil\QrAttendance\Ticket\SignedTicketResolver;
use Phil\QrAttendance\Ticket\SigningKey;

// A signed ticket, admitted at the door.
$key = SigningKey::fromBase64('k2026', $_SERVER['TICKET_SIGNING_KEY']);
$code = new SignedTicketIssuer($key)->issue(Credential::of('R-1042', checkpoints: [CheckpointId::of('hall')]));
$desk = new CheckInDesk(new CredentialResolvers([new SignedTicketResolver([$key->verifyingKey()])]), $ledger, $clock);
$desk->scan($code, CheckpointId::of('hall'), DeviceId::of('gate-1'))->outcome;   // ScanOutcome::Admitted

// The code of a room, shown on its screen and scanned by an attendee.
$rooms = new RoomCodes([RoomKey::fromBase64('r2026', $_SERVER['ROOM_CODE_KEY'])], $clock);
$shown = $rooms->current(CheckpointId::of('session.42'));          // $shown->value, $shown->refreshAt
$scan = new RoomAttendance($rooms, $ledger, $clock)->attend($scanned, $registration, DeviceId::of('member-7'));
$scan->isAdmitted();
```

## Requirements

PHP 8.5 or later, with the sodium extension, and phil/checkin.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
