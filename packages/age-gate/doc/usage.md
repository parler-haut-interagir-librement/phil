# Usage

## Brackets, never a date of birth

A site offers one list of brackets, cut at its thresholds: `new AgeBrackets(13, 16, 18)` offers `0-12`, `13-15`,
`16-17` and `18+`. `AgeBrackets::quebec()` cuts at 14, the age from which a minor consents for themselves in Quebec,
and 18, the age of majority. Each `AgeBracket` has a key, such as `14-17` or `18+`, to put in the form; the words
shown beside it belong to your translations.

Offer every bracket whatever the content asks, in the same order, with no year filled in: the form then never tells
which answer opens a page. Never ask for a date of birth, which says more than the bracket and outlives the visit.

## Gates

An `AgeGate` holds the minimum age of a content item or a listing, such as the minimum age of a game table. Its
minimum age must be one of the thresholds of the brackets, so that every bracket offered decides it; a gate at 0 opens
to everyone, without asking.

`decide()` reads the visitor's signal and gives an `AgeDecision`:

| Decision | When | Then |
|---|---|---|
| `Allowed` | the whole bracket has reached the minimum age, or the gate is at 0 | show the content |
| `Refused` | the whole bracket is under the minimum age | show the refusal |
| `SignalNeeded` | no signal yet | show the brackets |
| `Undetermined` | a bracket from elsewhere straddles the minimum age | ask for a stronger signal, or refuse |

Only `Allowed` opens: `allows()` says so.

## The visitor's declaration

`AgeDeclarations` records the visitor's answer in an `AgeSignalStore`, with the moment from the clock. The first
answer stands: answering again gives back the signal already recorded, so a visitor refused at 14-17 who goes back
and picks 18+ is still refused for the visit. An answer that is not one of the brackets offered throws
`InvalidAgeSignal` and records nothing.

Keep the store to the visit, such as the session, never the visitor's account: the signal is then linked to nothing
else and is gone with the visit. Store what `AgeSignal::toArray()` writes — the bracket, the method and the moment —
and read it back with `AgeSignal::fromArray()`, which refuses anything else with `InvalidAgeSignal`. The order of
the three fields does not matter.

## Signals from elsewhere

A platform may give a bracket, such as Apple's declared age range, and a proof of age may assert one. Build an
`AgeSignal` with its `AssuranceMethod` — `Inference`, `Estimation` or `Verification`, after ISO/IEC 27566-1 — and pass
it to `AgeDeclarations::accept()`: it replaces the signal that stands only when its method is stronger. The gates do
not change, and a bracket that straddles their minimum age leaves them `Undetermined`. The library itself never reads
a face nor an identity document.

## Standards

- ISO/IEC 27566-1:2025, the age assurance framework: age ranges and thresholds rather than an age, and the methods
  of declaration, inference, estimation and verification.
- The guidance on age assurance of the Office of the Privacy Commissioner of Canada (2026-05-04): age assurance is not
  a condition of access by default, and it collects no more than the decision needs.
