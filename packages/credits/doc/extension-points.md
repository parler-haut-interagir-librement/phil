# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Add a language | Build a `Terms` with its words: every role, group, part and use of AI needs one, or it throws `MissingTerms` |
| Change a word | Build a `Terms` too: its constructor takes every word |
| Add a role | `Role::named()`, with its words by language and maybe the nearest MARC code |
| Add a group | `CreditGroup::of()`, with its id and its heading by language |
| Change who counts as a creator | Give the exports another list of `Relator` |
| Write another page | Read `Credits`: its groups, attributions and rights are public, and `Rights::text()` gives the words |
| Store the credits | Keep `CreditsJson::encode()` in a JSON column beside the work |
