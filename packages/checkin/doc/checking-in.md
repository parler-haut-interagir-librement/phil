# Checking in

## Codes

A `CredentialCode` is what a device read: the payload of a scanned code, or a number typed at the desk. It is valid
UTF-8 without control characters, from 1 to 512 bytes, and is taken as it is: a scanner's line feed is removed by
the device. Whoever holds a code gets in, so the library treats it as a secret: no check-in records it, no exception
message names it, and an offline device only receives `fingerprint($key)`, its HMAC-SHA256 under a key of the
manifest. A number typed at the desk suits online check-in only: an offline manifest asks codes of 64 bits by default
(see [Offline](offline.md)).

## Credentials

A `Credential` is what the application says a code stands for:

| Part | Meaning |
|---|---|
| `id` | The application's identifier, 1 to 128 printable ASCII characters: what check-ins name. |
| `label` | What the staff sees — a name, a category of ticket —, or null. |
| `checkpoints` | The `CheckpointId`s it opens; none opens them all. |
| `validFrom`, `validUntil` | When it opens and closes, each optional, to the second. |
| `maxEntries` | How many times it lets its holder in: one by default, null without limit. |
| `status` | `CredentialStatus::Active` or `Revoked`: a refunded ticket, a cancelled registration. |

```php
$pass = Credential::of('reg-4411', 'Élise Tremblay', [CheckpointId::of('hall'), CheckpointId::of('stage')], $friday, $sunday, null);
```

## The admission policy

`AdmissionPolicy` decides a scan on the credential, its attendance, the checkpoint, the direction and the instant, in
this order:

1. a revoked credential is `Revoked`;
2. a checkpoint it does not open is `WrongCheckpoint`;
3. an exit is `CheckedOut` when the holder is inside or their presence is [to verify](#a-presence-to-verify),
   `NotInside` otherwise;
4. an entry before the opening, less the early window, is `NotYetValid`;
5. an entry after the closing is `Expired`;
6. an entry of a holder inside under anti-passback, unless their presence is to verify, or of a credential whose
   entries are used, is `AlreadyAdmitted`;
7. any other entry is `Admitted`.

`earlySeconds` (0 to 86 400, none by default) lets people in before the opening, when the doors open early.
`antiPassback` (on by default) refuses a second entry until the holder checks out, so that a code passed back over
the fence admits nobody else; turned off, an unlimited credential comes in as often as it is scanned.

The decision is pure: the same inputs give the same outcome, at the desk and on an offline device, whose script
follows the same order.

## Attendance

`Attendance` is where a credential stands: its `entries`, whether its holder is `inside`, `lastEntryAt`, and a
`version` that counts the admissions and check-outs recorded. An `Admitted` check-in adds an entry and puts the
holder inside; a `CheckedOut` one lets them out; a refusal changes neither the entries nor whether they are inside.

### A presence to verify

`inside` follows the order the check-ins were **recorded**, and a journal made offline may arrive late: a holder comes
in, leaves by a door that is offline, comes back by another, and only then is their exit synchronised. They are on the
site, and `inside` is false. `toVerify` is then true: the last check-in recorded was made offline, and the instants of
the scans contradict it. It is true as well when their return was refused as `AlreadyAdmitted` before the exit arrived,
and when an entry arrives after a later exit.

It is true too when a holder inside was refused their exit, online or offline, because their credential is revoked or
does not open that door: they may have left all the same, and `exitRefusedAt` keeps the instant. Their next entry or
exit settles it; a revoked credential has neither any more, and its presence stays to verify.

Nobody is held back for that doubt: anti-passback lets in a holder whose presence is to verify, within their entries,
and `ScanResult::$toConfirm` is then true, for the desk to warn the team, who looks at who came in. A replayed scan does
not say it again.

The library does not settle the doubt by sorting the scans: the clock of a device may be wrong. A list kept for the
safety of the people on a site holds whoever is `inside` **or** `toVerify`, marked “to verify”, and the team goes and
looks. The next scan made online settles it, in either direction.

Two clocks that disagree can hide the contradiction: with an exit dated after the return, nothing says that there is
something to verify. Keep the devices on the time of the network.

## The passes of several days

A weekend or festival pass lets its holder in on several days. `Report\PassReport` says what became of them: on which
days each pass came in, how many came each day, and how many came on no day, one, two… or every day — who used the
whole pass, and who could have bought a day.

```php
use Phil\Checkin\Report\PassReport;

$report = PassReport::of($passIds, ['2026-07-10', '2026-07-11', '2026-07-12'], new DateTimeZone('America/Toronto'), $ledger->admissionsOf($passIds));

$report->daysByPass;         // ['P-1' => ['2026-07-10', '2026-07-12'], 'P-2' => [], …]
$report->passesByDay();      // ['2026-07-10' => 412, …]
$report->passesByDaysCome(); // [0 => 31, 1 => 120, 2 => 207, 3 => 642]
$report->everyDay();         // the passes that came every day
$report->never();            // those that never came
$report->admissionsOutside;  // their admissions on no day of the report
```

A pass came on a day when it was admitted at least once that day, at any checkpoint, in the time zone given — the
event's, so that an admission at 23:30 counts on its evening. An admission made offline counts as the holder met it at
the door. Refusals, check-outs and the credentials that are not passes are left out. The passes are credential
identifiers, those never scanned included; the days are 1 to 31 dates. The check-ins come from a ledger that
implements `Contract\AdmissionHistory`, as `InMemoryCheckInLedger` and the Doctrine ledger of `phil/checkin-bundle` do,
or from any other source.

## The desk

`CheckInDesk::scan()` resolves the code, reads the attendance, decides and records a `CheckIn`, refusals included:
the staff can see who was turned away and why. An unknown code records nothing.

```php
$result = $desk->scan($code, CheckpointId::of('hall'), DeviceId::of('door-1'), Direction::In, ScanId::of($fromDevice));
```

The `ScanResult` gives the `outcome`, the `credential`, the `attendance` once recorded — `lastEntryAt` says when a
holder refused as already admitted came in —, the `checkIn`, and `replayed`.

### One scan, one record

A device draws a `ScanId` for each scan and sends it with the code. A scan sent again under the same identifier — a
retry after an answer lost on a weak network — is not decided again: the desk answers with the check-in recorded the
first time, `replayed` set. The scan must be the same: its code stands for the credential recorded, at the same
checkpoint, from the same device, in the same direction. Any other scan under an identifier already recorded — an
unknown code, another credential, another door — is answered `Collision`: nothing is recorded, and neither the outcome
nor the check-in recorded under the identifier is given back, so that an identifier guessed or seen gets nobody in and
reveals no one's entry. The device sends the scan again under a new identifier. Without an identifier, the desk draws
one.

### Two doors, one entry

An admission or a check-out carries its sequence, one more than the version of the attendance it was decided on, and
the ledger records it only if that version is still the last. When two devices scan the same single-entry ticket at
once, one records first; the other's record is refused, and the desk decides again on the new attendance — this time
`AlreadyAdmitted`. After three refusals in a row, it throws `LedgerContention`, and the scan can be sent again under
the same identifier.

## Device profiles

A `DeviceProfile` closes the list of what a device may do at a checkpoint, as `DeviceAction` cases; an action no
profile lists is refused, whatever the device asks:

| Profile | `CheckIn` | `CheckOut` | `WorkOffline` | `ShowHolder` | `SearchByName` |
|---|---|---|---|---|---|
| `Kiosk` | yes | no | no | no | no |
| `Scanner` | yes | yes | yes | yes | no |
| `Desk` | yes | yes | yes | yes | yes |

A self-service kiosk nobody staffs lets holders in by their code and nothing else: whoever stands in front of it can try
codes or names, so it shows no label and finds nobody by name, and whoever carries it away holds no manifest. A door
scanner held by the staff also sees holders out, works offline and shows the label; only a staffed welcome desk finds a
holder by name.

```php
if (!$profile->allows(DeviceAction::scan($direction))) {
    // refuse the scan before the desk records anything
}
```

The application gives each device its profile from who is signed in on it, never from what the device says of itself.
The desk does not read the profile: the caller asks it before the scan, and `OfflineSync::apply()` takes it to reject
the scans of a journal it does not allow. `phil/checkin-bundle` does both for its endpoints.
