# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `DuplicateDetector` | Compares two records, finds the candidates of one, scans a set by blocking. |
| `Record` | A record as the detector reads it: an identifier, its fields, and those emptied on purpose. |
| `Rule` | How one field weighs: normalizers, similarity, levels, sensitive or not. |
| `Level` | One level of agreement: from a similarity, its chances m and u, its weight in bits. |
| `Thresholds` | Where a score turns into a verdict. |
| `Verdict` | `Duplicate`, `Review` or `Distinct`. |
| `Comparison` | Two records compared: score, verdict, each field's part, agreements, contradictions, probability. |
| `FieldScore` | What one rule gave: outcome, similarity, level, weight. |
| `FieldOutcome` | `Compared`, `Missing` or `Sensitive`. |
| `ScanResult` | What a scan found and what it left out. |
| `Limits` | The bounds of a call: value length, records, block size, pairs, merge. |
| `InMemoryDismissedPairs` | The dismissed pairs in memory. |
| `Similarity\SimilarityInterface` | How alike two values are, from 0 to 1. |
| `Similarity\Exact` | The same bytes or not. |
| `Similarity\Levenshtein` | The edit distance, in characters. |
| `Similarity\JaroWinkler` | Jaro with Winkler's prefix. |
| `Similarity\Trigram` | The three-character sequences in common. |
| `Similarity\TokenSet` | The words in common. |
| `Normalizer\NormalizerInterface` | Brings a value to the form its rule compares. |
| `Normalizer\Casefold` | Lower case and single spaces. |
| `Normalizer\StripAccents` | The combining marks removed. |
| `Normalizer\DigitsOnly` | The ASCII digits only. |
| `Blocking\BlockingKeyInterface` | The keys of a record for a scan. |
| `Blocking\FieldValue` | The normalized value of a field as the key. |
| `Blocking\FieldPrefix` | The first characters of that value as the key. |
| `Contract\DismissedPairsInterface` | The pairs a person said are not duplicates. |
| `Merge\MergePlanner` | Plans a merge, field by field. |
| `Merge\MergePlan` | The merge proposed: survivor, merged records, decisions, originals. |
| `Merge\FieldDecision` | The value of one field in a merge, every record's value, and the records that emptied it. |
| `Exception\DuplicateDetectorExceptionInterface` | Every exception of the package. |
| `Exception\InvalidConfiguration` | A rule, a level, a threshold, a blocking key or a bound out of its limits. |
| `Exception\InvalidRecord` | A record that cannot be compared. |
| `Exception\InvalidMerge` | A merge that cannot be planned. |
| `Exception\LimitReached` | More records than the bound in one call. |
