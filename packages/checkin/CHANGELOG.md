# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/checkin` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.2-alpha.

### Added

- `ScanResult::$toConfirm`: the holder was let in while their presence was to verify. Nobody is held back: the desk warns
  the team, who looks at who came in.

### Changed

- Anti-passback no longer refuses the entry of a holder whose presence is to verify. Entries used up are still refused.

### Fixed

- A holder who came back is no longer simply out when their exit, scanned offline at another door, is synchronised after
  their return: `Attendance::$toVerify` is true, until the next scan made online. **A safety list that reads `inside`
  alone still misses them: read `inside` or `toVerify`.** The library does not sort by the clocks of the devices.
- Such an exit is recorded with `AlreadyAdmitted` as its conflict, and its status is `Conflict` rather than `Recorded`.
- The exit of a holder whose presence is to verify is `CheckedOut`, no longer refused as `NotInside`.
- `Attendance::$lastEntryAt` is the latest entry, no longer the last one synchronised, in `InMemoryCheckInLedger` too.
- A holder inside whose exit is refused, their credential revoked or the door not theirs, is `toVerify` as well: they may
  have left all the same.
- `Attendance::restore()` takes four more optional arguments, `lastExitAt`, `turnedAwayAt`, `lastOffline` and
  `exitRefusedAt`: a ledger of your own that leaves them out never has a presence to verify. An entry of the offline
  manifest ends with `toVerify`.

## 0.3.1-alpha - 2026-12-22

### Fixed

- An offline manifest lasts the time set around a change of time, when the clock runs in a timezone that has one: it was
  an hour off.

## 0.3.0-alpha - 2026-12-18

### Added

- `Offline\SyncReport::recorded()`: the check-ins the synchronisation wrote, `Recorded` and `Conflict`, in the order
  applied, and `SyncReport::add()` takes the check-in written for a scan as its third argument.
- `DeviceProfile` (`Kiosk`, `Scanner`, `Desk`) and `DeviceAction` (`CheckIn`, `CheckOut`, `WorkOffline`, `ShowHolder`,
  `SearchByName`): what kind of device checks in, with the closed list of what it may do; `actions()`, `allows()` and
  `DeviceAction::scan()`.
- `Offline\OfflineSync::apply()` takes the device's profile as an optional fourth argument, and rejects the scans it
  does not allow.

### Changed

- Requires `phil/ddd` 0.1, the vocabulary shared by the libraries and bundles that model a domain. `InvalidCheckin`
  implements `Phil\Ddd\Exception\DomainError`: an application catches it with the other errors of the domain in a single
  `catch`. `InvalidOfflineBatch`, `ManifestTooLarge`, `WeakManifestCodes` and `LedgerContention`, a malformed batch,
  limits of the catalog and a contention of the ledger, stay as they were.

### Security

- What follows a synchronisation can read the check-ins written rather than the scans sent. A journal may repeat an
  identifier for another scan: the report then names that identifier twice, and an application matching its statuses
  back to the scans by identifier could publish a scan never recorded, or miss the one recorded.
- Device profiles close the list of what a device may do, after CVE-2026-131166 of pretix, where a kiosk could search
  attendees by name: a `Kiosk` lets holders in by their code, online, and does nothing else — no exit, no manifest, no
  label, no search by name; only a `Desk` searches by name. A journal sent under a profile that does not work offline is
  rejected whole.
- Tested after CVE-2026-127138 of pretix, a revocation bypassed offline: a revoked credential stays in the manifest,
  flagged revoked, and is refused from it once the network is cut; an admission made offline on a manifest older than
  the revocation is recorded with `Revoked` as its conflict.

## 0.2.0-alpha - 2026-12-15

### Added

- `Report\PassReport`: what became of the passes of several days — the days each pass came in, in the event's time
  zone, the passes of each day, how many came on no day, one, two or every day, those that came every day and those
  that never came, and their admissions on no day of the report; 1 to 31 days.
- `Contract\AdmissionHistory::admissionsOf()`: the admissions of credentials read back in the order scanned, for a
  report; implemented by `InMemoryCheckInLedger`.

## 0.1.1-alpha - 2026-12-08

### Changed

- `ScanId::generate()` gives a UUID v7 from `symfony/uid`, now required, in lowercase RFC 9562 form (36 characters,
  ordered by creation time) instead of 32 random hexadecimal digits; it remains a valid `ScanId::of()` value.

## 0.1.0-alpha - 2026-11-11

### Added

- `CheckpointId`, `DeviceId` and `ScanId`: identifiers of 1 to 64 letters, digits, `.`, `_`, `:` or `-`;
  `ScanId::generate()` draws 128 random bits.
- `CredentialCode`: what a device read, valid UTF-8 without control characters, at most 512 bytes, never recorded;
  `fingerprint()`, its HMAC-SHA256 under a key; `estimatedBits()`, its strength from its length and alphabet.
- `Credential` and `CredentialStatus`: the application's identifier, a label for the staff, the checkpoints it opens,
  its opening and closing, its entries — one by default, or any number — and whether it is revoked.
- `Attendance`: the entries of a credential, whether its holder is inside, the last entry, and the version that
  counts the check-ins that changed it.
- `Direction`, `ScanOutcome` and `AdmissionPolicy`: entries and exits decided in a fixed order — revoked, wrong
  checkpoint, check-out, not yet open with an early window, closed, already admitted under anti-passback or with its
  entries used, admitted.
- `CheckIn`: one scan of a known credential with its decision, the sequence of an admission or a check-out, and the
  conflict of a scan made offline.
- `CredentialResolver`, `CheckInLedger` and `CredentialCatalog`, the ports of the application; `CredentialResolvers`,
  several resolvers asked in their order; `CatalogEntry`, a credential with one of its codes.
- `CheckInDesk` and `ScanResult`: a code resolved, decided and recorded, refusals included, once per scan
  identifier, decided again up to three times when another scan of the credential is recorded first; a scan sent
  again is replayed only when its credential, checkpoint, device and direction match the one recorded, and answered
  `ScanOutcome::Collision` otherwise, without the outcome or the check-in recorded.
- `InMemoryCheckInLedger`, a ledger for tests.
- `ManifestIssuer`, `OfflineManifest` and `ManifestEntry`: the credentials of a checkpoint for a device, under the
  fingerprints of their codes with a key of the manifest, their attendance read in chunks of 500, labels only when
  asked, valid 12 hours by default and bounded to 10 000 credentials by default; codes under 64 bits refused by
  default, since the manifest carries its key.
- `OfflineScan`, `OfflineBatch`, `OfflineSync`, `SyncStatus` and `SyncReport`: the journal of a device read, at most
  500 scans, and recorded by instant with the device's decision, a conflict when the ledger decides otherwise, a
  duplicate when the same scan is already recorded, a collision when its identifier is recorded for another scan,
  rejected when the credential is unknown or the instant out of bounds; the ledger's attendance follows the
  device's claim.
- `CheckinException`, implemented by `InvalidCheckin`, `InvalidOfflineBatch`, `LedgerContention`,
  `ManifestTooLarge` and `WeakManifestCodes`.
- The fuzz target of the journals and the benchmark of a scan, a decision, a fingerprint, a manifest and a journal.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
