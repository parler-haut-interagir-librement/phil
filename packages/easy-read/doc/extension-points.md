# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the versions elsewhere | Implement `Contract\EasyReadStoreInterface` and pass it to `EasyRead`. |
| Change a limit, leave a rule out | Pass a `Checker` with the rules to run, each with its `Rule\Limits`. |
| Add a rule of the house style | Implement `Contract\RuleInterface` and add it to the checker's rules. |
| Ask for more readers | Pass the number of panel approvals, 1 to 20, as the last argument of `EasyRead`. |
| Tell an author their version was validated, update a page | Listen to `Event\VersionDrafted`, `Event\VersionValidated` and `Event\VersionWithdrawn` on the PSR-14 dispatcher. |
| Decide who reviews in which role | Check it in the application before it calls `review()`. |
| Freeze time | Pass a PSR-20 clock. |

## Implementing a rule

- `id()` gives a fixed identifier, 1 to 40 lowercase letters, digits or `-`.
- `check()` reads the `Document`, its paragraphs of `Sentence`, each with its text and its words, and yields a
  `Finding` per thing found, with the rule's identifier and the place `Document::sentences()` gives.
- A rule that knows nothing of the language finds nothing, rather than guessing.
- The checker keeps 1 000 findings at most; a rule need not bound itself.

## Implementing the store

- Key the versions by identifier and index them by content item; give back a content item's versions in the order they
  were created, a page at a time.
- `findValidated()` finds the validated version of a content item, a level and a locale: a unique key on those three,
  limited to validated versions, keeps one at most.
- Keep the audience, the justifications and the reviews with the version, in a JSON column or in tables of their own.
- `versionsInvolving()` gives the versions a member wrote, revised, reviewed in their current round or withdrew;
  `forgetMember()` sets those names to null and keeps the versions; `forgetContent()` deletes a content item's
  versions.
- The library checks every identifier, bound and step before it calls the store: the store keeps what it is given.
