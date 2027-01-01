# Privacy

## What is kept

| Table | Holds | Erased |
|---|---|---|
| `phil_guardian_consent_minor` | The member's identifier, their jurisdiction, the day they reach the age of consent, when the notice was last tried and when they were told | With the account, or by the application once the member is of age |
| `phil_guardian_consent_request` | The request: the guardian's identifier and address, the features asked, the version of the text, the expiry, the hash of the token | When answered, or by the sweep `retention_days` after it expires |
| `phil_guardian_consent_proof` | Each decision, dated: the feature, granted or refused, by whom, on which version of the text, in answer to which request | With the account; the guardian's identifier is forgotten when the guardian asks |

The date of birth is never kept: the application reads it, the library keeps only the day the age of consent is
reached. The token of a link is never kept either: only its HMAC under the active key of `token_keys`.

## The identifiers of the guardians

A guardian has no account: the bundle names them by `guardian-` followed by the HMAC-SHA256 of their address in
lowercase, under `guardian_key`. The same address always gives the same guardian, whatever its case, and the address
cannot be read back from the identifier. A new `guardian_key` would make every guardian a new one, no longer able to
withdraw what they granted: the key is never changed.

## With phil/privacy-bundle

When phil/privacy-bundle is installed, the bundle registers `GuardianConsentPrivacy` as its exporter and its eraser,
module `guardian_consent`:

| Subject | Export | Erasure |
|---|---|---|
| A member's identifier | Their minor's record, their requests and their proofs | Deleted |
| An email address | The requests sent to that guardian and the proofs they gave | The requests deleted; the proofs kept, the guardian's identifier removed |

A subject with an `@` is a guardian's address; any other is a member's identifier. The proofs of a member's consents
are their record, kept as long as the account: a guardian who asks to be forgotten leaves them without a name.
The erasure runs in one transaction.

## The handover notice

`HandoverDue` says the member has reached the age of consent, not that an email left. If the process stops between the
sending and the record, the member may get the notice twice.
