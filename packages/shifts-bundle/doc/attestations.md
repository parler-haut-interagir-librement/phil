# Attestations and background checks

A role can ask attestations of its volunteers — a first-aid card, a food-handling certificate — and, when it works with
minors, a background check. The bundle refuses a volunteer who lacks them on every path into a shift: signing up,
expressing interest, a coordinator's assignment, the allocation and the swap board. A coordinator does not override
it. The rules, and what the library keeps, are those of
[phil/shifts](https://github.com/ph-il/shifts/blob/main/doc/attestations.md).

## Turning it on

```yaml
phil_shifts:
    attestations:
        required:
            ROLE_FIRST_AID: [first-aid-card]
            ROLE_KIDS_CORNER: [food-handling]
        roles_with_minors: [ROLE_KIDS_CORNER]
        check_months: 36
        notice_days: 30
```

A role is the one a shift requires. A role listed nowhere asks nothing; with the defaults, nothing is asked at all. A
role or a kind that is not an identifier, or the kind `background-check`, is refused when the container is built.

## Recording

`Application\Attestations` records what a coordinator saw:

```php
$attestations->record('ada', 'first-aid-card', $issuedAt, $expiresAt); // replaces the one of that kind
$attestations->revoke('ada', 'first-aid-card');
$attestations->recordCheck('ada', $checkedAt, CheckResult::Cleared);    // replaces the previous check
$attestations->missing('ada', $shift);                                 // ['background-check']
```

Of a background check, only its date and its result are stored: not the report, not what it found, not who ran it. A
check dated after now is refused. Revoking an attestation, or recording a check that is not cleared, takes nobody off a
shift they hold; a coordinator withdraws them if need be.

The bundle has no page to record them yet: an application calls the service from its own screen or command.

## Notices and purge

Run the command once a day:

```shell
php bin/console phil:shifts:attestations
```

It first dispatches an `ExpiryNotice` — the volunteer, the kind, `background-check` for a check, and the instant —
for each attestation and each cleared check that expires within `notice_days`, once: a renewal is noticed again. A
listener of the application sends the message; the notice holds no address. Then it deletes the attestations and the
checks that expired, so that nothing outlives what it was kept for. A check expires `check_months` after its date, by
the policy of the day: shortening it purges the older checks at the next run.

```php
#[AsEventListener]
final readonly class TellVolunteer
{
    public function __invoke(ExpiryNotice $notice): void
    {
        // Send the message to $notice->volunteer.
    }
}
```

## A volunteer's data

The export of phil/privacy-bundle holds the volunteer's attestations — kind, issued, expires — and the date and result
of their check; the erasure deletes them, with the tables `phil_shifts_attestations` and
`phil_shifts_background_checks` in its report.
