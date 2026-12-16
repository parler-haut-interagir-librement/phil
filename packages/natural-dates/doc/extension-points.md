# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Read another language | Implement `Language`: its code, its words as `Word` values, and how it says a reading back; pass it to `DateReader` |
| Read French or English otherwise | Extend neither class: implement `Language`, and reuse their words with `French::words()` or `English::words()` |
| Lean to the past | Pass `Preference::Past` in the `ReadingContext` |

A language's phrases are lowercase words, separated by single spaces, dashes or apostrophes; accents are compared
without their marks. `DateReader` refuses a language whose phrases break this rule, or that names a phrase twice,
with `InvalidLanguage`.
