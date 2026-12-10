# Personal data

## What an acceptance keeps

| Column | What |
|---|---|
| `member` | The member's stable identifier, as `member_resolver` gives it — never an email address with the default resolver |
| `policy`, `version` | Which version was accepted |
| `accepted_at` | When, from the clock, kept in UTC |
| `channel` | `signup`, `form`, `api` or `import` |
| `network` | With `network` enabled, the network of the request's address; otherwise nothing |
| `locale`, `text_sha256` | The locale of the text shown and the SHA-256 of its HTML ([Acceptance](acceptance.md#proving-the-text-accepted)); `NULL` on an acceptance recorded before 0.3 |

The address itself is never kept. With `network` enabled, `phil/ip-anonymizer` truncates it to a /24 for IPv4 and a
/48 for IPv6 by default; a text that is not an address keeps nothing. An application that wants another treatment —
a keyed digest, a coarser network — implements `AddressMasker`.

Acceptances are only ever added: a later acceptance stands beside the earlier ones, which remain the record of what
was accepted when. The bundle never updates one, and removes them only for an erasure.

## What a reminder keeps

The scheduled reminders note, in `phil_terms_reminder`, the member, the policy, the version and the day, in the site's time zone, each
reminder was sent, so that a run delivered twice reminds a member once a day. Each run deletes the notes of the days
before: a note is kept until the next run.

## Export and erasure

With `phil/privacy-bundle`, `AcceptancesPrivacy` is the module `terms` of an access or erasure request, for the member
the subject names: the export lists each acceptance — policy, version, moment, channel, network, locale and SHA-256
of the text —, the erasure deletes them all, and the member's reminder notes, and reports the stores `phil_terms_acceptance` and
`phil_terms_reminder` as deleted. It runs again on an erased member with the same report.

## Versions

The versions hold the texts of the policies and nothing about the members.
