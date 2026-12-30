# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/qr-attendance` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.3-alpha.

### Changed

- Requires `phil/checkin` 0.4, the minor version released with it, and no earlier one.
- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.1.2-alpha - 2026-12-18

### Security

- The documentation no longer says that a device offline admits a signed ticket from its issue: the browser desk of
  `phil/checkin-bundle` does not verify signed codes, and refuses offline those its manifest does not hold. A desk of
  `phil/checkin` that runs where the network does not reach verifies them with a `RevocationList` copied before the
  network goes. Tested after CVE-2026-127138 of pretix, a revocation bypassed offline: a ticket revoked, the network
  cut, the scan refused from the copy; and a revocation list that cannot be read admits nobody.
- Requires `phil/checkin` 0.3.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-12-16

### Changed

- Requires `phil/checkin` 0.2, the minor version published on 2026-12-15, and no earlier one.

## 0.1.0-alpha - 2026-12-08

### Added

- `KeyId`: the name of a key, written in every code it signs, 1 to 16 lowercase letters or digits.
- Signed tickets: `Ticket\SigningKey` and `Ticket\VerifyingKey`, Ed25519 keys drawn by libsodium and carried in
  URL-safe base64, the secret kept out of dumps; `Ticket\SignedTicketIssuer`, the code `T1~<key>~<payload>~<signature>`
  of a credential's identifier, checkpoints, opening, closing and entries allowed, never its label, at most 512 bytes;
  `Ticket\SignedTicketResolver`, the `CredentialResolver` of phil/checkin that reads a code only when its signature
  holds under one of 1 to 16 verifying keys, and gives back a revoked credential when `Ticket\RevocationList` or
  another `Ticket\RevocationListInterface` holds it.
- Room codes: `Room\RoomKey`, a secret of 32 to 64 bytes from which the MAC key is derived by HKDF-SHA256;
  `Room\RoomCodes`, the code `R1~<key>~<checkpoint>~<window>~<mac>` of a checkpoint, changing every 5 to 300 seconds
  and read for 0 to 4 windows after its own, its MAC checked in constant time before its window; `Room\RoomCode`,
  `Room\RoomCodeCheck` and `Room\RoomCodeStatus`.
- `Room\RoomAttendance` and `Room\RoomScan`: an attendee's scan of a room code recorded through the check-in desk at
  the code's checkpoint, under the admission policy and in the ledger of phil/checkin.
- `Exception\QrAttendanceExceptionInterface` and `Exception\InvalidQrAttendance`.
- The fuzz targets `ticket` and `room-code`, and the benchmark `QrAttendanceBench`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
