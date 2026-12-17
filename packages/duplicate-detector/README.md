# phil/duplicate-detector

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/duplicate-detector/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/duplicate-detector)

**Finds the records that describe the same person, place or event, weighs each field in bits to explain why, and plans
their merge for a person to approve.**

phil/duplicate-detector compares records field by field, as the Fellegi-Sunter model of record linkage does: each
field has a **rule** — its normalizers, its similarity and its levels of agreement —, and each level weighs log2(m / u)
**bits**, where m is the chance that two records of the same thing agree that much and u the chance that two records of
different things do. The weights add up to a **score**, and two thresholds turn it into a **verdict**: `Duplicate`,
`Review` or `Distinct`. A person sees each field's part: the fields that speak for the match and the
**contradictions** that hold it back.

It never merges on its own. A duplicate is proposed; `MergePlanner` plans the merge field by field, keeps what the
records share, shows where they differ, lets a person choose the value that wins, and keeps the original records whole
so that the application can journal the merge and undo it.

A scan compares only the records that share a **blocking key** — a postal code, the first letters of a name —, never
every record with every other, within bounds on the records, the size of a block and the pairs compared. The pairs a
person **dismissed** are never proposed again. A **sensitive** field, such as a birth date, is read only when the caller
says it may be.

It is a plain PHP library on `ext-intl` and `ext-mbstring`.

## Status

| Part | State |
|---|---|
| Per-field rules weighed in bits, Fellegi-Sunter levels, a score and three verdicts | Implemented and tested |
| Five similarities: exact, Levenshtein, Jaro-Winkler, trigrams, word sets | Implemented and tested |
| Three normalizers: case and white space, accents, digits | Implemented and tested |
| Each field's part shown: agreements, contradictions, missing and sensitive fields, a probability from a prior | Implemented and tested |
| Candidates of one record; a scan by blocking keys, bounded, with the blocks left out named | Implemented and tested |
| Dismissed pairs, never proposed again; an in-memory store | Implemented and tested |
| A merge plan for a person: values kept, conflicts, choices, original records kept | Implemented and tested |
| A Doctrine store of the dismissed pairs, review screens, applying a merge in Symfony | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, building the detector. |
| [Detecting duplicates](doc/detecting.md) | Rules, levels and weights, similarities, normalizers, verdicts, candidates, scans, blocking, dismissed pairs, sensitive fields. |
| [Merging](doc/merging.md) | The merge plan, conflicts and choices, and what the application applies. |
| [Extension points](doc/extension-points.md) | The ports and arguments an application chooses or replaces. |
| [Testing](doc/testing.md) | The package's tests, fuzz target and benchmark, and how to test code that detects. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/duplicate-detector
```

```php
use Phil\DuplicateDetector\DuplicateDetector;
use Phil\DuplicateDetector\Level;
use Phil\DuplicateDetector\Normalizer\Casefold;
use Phil\DuplicateDetector\Normalizer\StripAccents;
use Phil\DuplicateDetector\Record;
use Phil\DuplicateDetector\Rule;
use Phil\DuplicateDetector\Similarity\Exact;
use Phil\DuplicateDetector\Similarity\JaroWinkler;

$names = [new Casefold(), new StripAccents()];
$detector = new DuplicateDetector([
    new Rule('name', new JaroWinkler(), [new Level(0.95, 0.9, 0.01), new Level(0.85, 0.06, 0.05), new Level(0.0, 0.04, 0.94)], $names),
    Rule::agreement('email', new Exact(), 0.9, 0.0001, normalizers: [new Casefold()]),
]);

$comparison = $detector->compare(
    new Record('42', ['name' => 'Hélène Côté', 'email' => 'h.cote@example.org']),
    new Record('97', ['name' => 'HELENE COTE', 'email' => 'H.Cote@example.org']),
);

$comparison->score;            // 19.6 bits
$comparison->verdict;          // Verdict::Duplicate
$comparison->contradictions(); // []
```

## Requirements

PHP 8.5 or later with `ext-intl` and `ext-mbstring`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
