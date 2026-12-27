# The ledger

Every recognition, correction and "not helpful" is an `Entry` of the member's ledger. The points are read from it
each time, never stored.

## Recognizing a contribution

```php
$change = $reputation->recognize('helpful', $peer, $author, 'answer:42');
```

The kind names one of the rules; the peer is the member who recognizes, the author the one who earns; the subject
names what was recognized — `answer:42`, `course/intro-php/review/7` — in 1 to 191 letters, digits, `.`, `_`, `:`,
`/` or `-`. A member is a stable identifier of the application, never an email address.

- A peer gives a kind of recognition **once per subject**: the same call again changes nothing. A peer may give
  several kinds on the same subject — `helpful` then `accepted` — and recognize several subjects.
- **Nobody recognizes their own contribution**: `SelfRecognitionRefused`.
- The call gives a `ReputationChange` — from, to, `delta()`, the cause — when the points moved, and `null` when they
  did not: once the day's cap is reached, or when serial voting annulled the recognition.

Who may recognize — a level of trust, a member of the course — is the application's decision, made before it calls.

## Withdrawing a recognition

```php
$reputation->retract('helpful', $peer, $author, 'answer:42');
```

The entry is removed, and with it exactly what it gave. A recognition the cap had held back that day counts in its
place, so the points may not move at all. Withdrawing what was never given changes nothing.

## How the points are read

The ledger is read in the order it was recorded, day after day, in the time zone of the rules:

1. A member starts at the starting points.
2. Each day adds its capped points, up to the daily cap, in the order they came; then its uncapped points and its
   corrections.
3. At the end of each day, the total is raised to the floor if it fell under it.

The floor is applied day after day: a member corrected under the floor stands at the floor, and earns from there the
next day, not from a debt.

`standingOf()` gives the points, the capped points counted today and those the cap still lets the member earn today;
`pointsOf()` gives the points alone. Reading is one pass over the member's entries.

## Serial voting

When the recognitions one peer gives the same member in a day reach the serial voting threshold, all of the day's
recognitions between them are **annulled**: they stay in the ledger, count nothing, and show as annulled in the
history. A `SerialVotingDetected` event — the voter, the member, the day and the number annulled — is dispatched once,
for the moderation to warn the voter. Further recognitions from that peer to that member the same day are recorded
annulled. The next day starts afresh.

The annulment is automatic because it only removes points the votes gave; any sanction of the voter goes through a
person.

## Corrections

```php
$reputation->correct($member, -50, $moderator, 'Answers copied from another site');
```

A moderator corrects a reputation by hand, up or down, by 1 to 100 000 points, with a reason of 1 to 500 characters
shown in the member's history. A correction counts outside the cap and never takes the member under the floor; each
is its own entry. Nobody corrects their own reputation.

A form may be sent twice by a double click: give `correct()` a key of the form as its last argument, `once`, and the
same correction sent again under that key returns `null` and records nothing.

Only a correction lowers a reputation. A report never removes points by itself: the moderation decides, and corrects
if it must.

## Not helpful

```php
$reputation->markNotHelpful($peer, $author, 'answer:42');
$reputation->withdrawNotHelpful($peer, $author, 'answer:42');

$reputation->notHelpfulOf($author); // ['answer:42' => 3]
```

A peer who finds a contribution not helpful tells its author privately, once per subject. It is worth no points, is
left out of the history and never counts toward serial voting. `notHelpfulOf()` gives, per subject, how many peers said
so: for the author's eyes only.

## The history

```php
foreach ($reputation->historyOf($member, 50) as $line) {
    // $line->type, ->kind, ->subject, ->points, ->counted, ->annulled, ->reason, ->at
}
```

The history gives 1 to 500 lines, newest first: each recognition and correction with the points asked and those
counted — fewer once the cap is reached, none when annulled — and the reason of a correction. It never names the peer
who recognized: it explains the number, it does not expose the voters.

## Forgetting an account

```php
$changes = $reputation->forgetVoter($member);   // what the member gave
$reputation->forgetMember($member);             // what the member received
```

When an account is erased, `forgetVoter()` removes every recognition and "not helpful" the member gave, and gives the
changes of the members whose points moved; the corrections they made as a moderator stay, since they belong to the
corrected member's record. `forgetMember()` removes the member's whole ledger.
