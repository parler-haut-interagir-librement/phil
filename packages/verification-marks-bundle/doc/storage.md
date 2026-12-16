# Storage

## The tables

`phil_verification_marks` holds every mark, standing and revoked, one row each:

| Column | Type | What it holds |
|---|---|---|
| `id` | string, 26 | The ULID of the mark, its primary key |
| `subject_type`, `subject_id` | string, 32 and 191 | The subject the mark is about |
| `kind` | string, 16 | `link`, `domain`, `granted`, `membership` or `automated` |
| `claim` | string, 2048 | What was verified: the site, the domain, the statement, the organization's key, or nothing |
| `standing_key` | string, 64, null | A SHA-256 of the subject, the kind and the claim while the mark stands, null once revoked |
| `issuer` | string, 191, null | The verifier or spokesperson who gave it; null for a proof, or once forgotten |
| `issued_at`, `checked_at` | `datetime_utc_immutable` | When it was issued, and when its proof was last read |
| `proof` | string, 2048, null | Where the proof was read: the profile address of a link, the proof of a domain |
| `revoked_at` | `datetime_utc_immutable`, null | When it was revoked |
| `revoked_by` | string, 191, null | The member who revoked it, null when the library or its subject did |
| `revocation_reason` | text, null | Why |

Its indexes: `standing_key`, unique; the subject and its marks in order; the kind and the revocation; the kind and the
last check, for the rechecks; the issuer; the member who revoked.

`phil_verification_challenges` holds the domain challenges that wait, one per subject and domain, its primary key: the
proof's name, its token, when it started and until when it waits.

On MySQL and MariaDB the identifiers and the claims take the `utf8mb4_bin` collation, so that they compare byte by byte,
as PostgreSQL and SQLite compare them.

## One standing mark per claim

Every platform lets a unique index hold many nulls: `standing_key`, filled only while the mark stands, keeps one
standing mark per subject, kind and claim, whatever the length of the claim. Of two requests that confirm the same site
at once, the second meets the index and gets `StandingMarkExists`. The `INSERT` runs in a transaction of its own — a
savepoint when the application's is open —, so that the refusal does not abort the application's transaction on
PostgreSQL.

The marks are read in the order they were issued, by instant then by identifier, a ULID that grows with time. A row the
bundle never writes — an unknown kind, a malformed identifier or instant — is refused with `StoredMarkUnreadable` rather
than guessed at.

The role of the application needs `SELECT`, `INSERT`, `UPDATE` and `DELETE` on both tables.

## Challenges

A new challenge for the same subject and domain replaces the one before, and a domain proven removes its challenge. An
expired challenge is never accepted, but stays in the table until one of these happens or its subject is erased.

## Privacy

With phil/privacy-bundle installed, the module `verification_marks` answers a member's requests:

- the export gives every mark about the member, standing and revoked, and every mark they issued or revoked, as
  `Mark::toArray()` writes them;
- the erasure removes the marks about the member and their challenges, then takes their name off the marks they issued
  or revoked; the report says `deleted` for the first two and `anonymised` for the last. Running it again finds nothing
  more and reports the same.

When an organization or another subject is deleted, the application calls `VerificationMarks::forgetSubject()`.
