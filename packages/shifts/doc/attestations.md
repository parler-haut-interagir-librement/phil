# Attestations and background checks

A role can ask more of a volunteer than the role itself: a first-aid card, a food-handling certificate, and, for a role
that works with minors, a background check. `Clearance\Requirements` says what each role asks; the volunteer's
`Attestation` list and `BackgroundCheck` answer it. A shift that requires no role, or a role listed nowhere, asks
nothing.

## What is kept

An `Attestation` is a volunteer, a kind — `first-aid-card`, a lowercase identifier — and two instants: when it was
issued and when it expires. Neither the document nor its number is kept: a coordinator saw it, and that is all a shift
needs.

A `BackgroundCheck` is a volunteer, the instant of the check and its `CheckResult`, `Cleared` or `NotCleared`, and
nothing else: not the report, not what it found, not who ran it. How long a check holds is the policy's, not the
check's, so that a stricter policy applies at once to the checks already recorded.

## The requirements

```php
use Phil\Shifts\Clearance\Requirements;

$requirements = new Requirements(
    attestations: ['first-aid' => ['first-aid-card'], 'kids-corner' => ['food-handling']],
    rolesWithMinors: ['kids-corner'],
    checkMonths: 36,
    noticeDays: 30,
);

$requirements->of($shift);                                // ['food-handling', 'background-check']
$requirements->missing($shift, $attestations, $check);    // what the volunteer lacks
$requirements->assertCleared($shift, $attestations, $check);
```

| Bound | Value |
|---|---|
| A role | The rules of a role of a shift. |
| A kind of attestation | The rules of an identifier of a shift; `background-check` is reserved for the check. |
| `checkMonths` | 1 to 120 months a check holds, 36 by default. |
| `noticeDays` | 1 to 365 days before an expiry its notice goes out, 30 by default. |

What the shift asks must hold for **its whole window**:

- an attestation issued by the start of the shift and expiring at its end or later;
- a check made by the start, `Cleared`, and whose months of validity reach the end.

`assertCleared()` throws a `ShiftRefused` with `shift.background_check_required` when the check is missing, not cleared
or too old, else `shift.attestation_required` when an attestation is missing. The check is reported first, since it is
the one a coordinator cannot settle on the spot.

`Roster` does not read the requirements: an application calls `assertCleared()` before it signs a volunteer up,
assigns them or lets them take a swap. phil/shifts-bundle does it on every path, a coordinator's assignment included.

## Expiry and notices

`notices()` gives an `ExpiryNotice` for each attestation, and each **cleared** check, still valid now that expires
within the days of notice: the volunteer, the kind — `background-check` for a check — and the instant. A listener sends
the message; the notice holds no address.

An attestation expires at its `expiresAt`; a check at `expiryOf()`, its instant and the months of the policy. Once
expired, neither counts for any shift, and a store purges it: `checksExpiredBy()` gives the instant at or before which a
check has expired.
