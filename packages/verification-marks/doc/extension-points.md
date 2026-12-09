# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the marks elsewhere | Implement `Contract\VerificationMarksStoreInterface` and pass it to `VerificationMarks`. |
| Decide who grants, declares a robot, speaks for an organization or revokes | Implement `Contract\VerifierPolicyInterface` and pass it to `VerificationMarks`. |
| Name the TXT record and the well-known file | Pass the name as the last argument of `VerificationMarks`. |
| Tell an account it received or lost a mark | Listen to `Event\MarkIssued` and `Event\MarkRevoked` on the PSR-14 dispatcher. |
| Clear a cached profile, update a list of robots | Listen to `Event\MarkIssued` and `Event\MarkRevoked`. |
| Fetch pages and read TXT records | Use the application's HTTP client and resolver; the library reads what they give. |
| Freeze time | Pass a PSR-20 clock. |

## Implementing the store

- Key the marks by identifier and index them by account and by kind; give back an account's marks in the order they
  were issued, revoked ones included.
- `findStanding()` finds the standing mark of an account, a kind and a claim: a unique key on those three, limited to
  standing marks, keeps one at most.
- `subjectsWith()` gives each account once, in the order its first standing mark of the kind was issued, a page at a
  time.
- `provenCheckedBefore()` gives the standing links and domains last checked before a time, the oldest first: index the
  kind, the revocation and the moment checked.
- Keep the pending challenges keyed by account and domain; `saveChallenge()` replaces the one there.
- `marksInvolving()` gives the marks a member issued or revoked; `forgetMember()` sets those names to null and keeps the
  marks; `forgetSubject()` deletes an account's marks and challenges.
- The library checks every identifier, bound and right before it calls the store: the store keeps what it is given.
