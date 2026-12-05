# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Compare a field another way | Implement `Similarity\SimilarityInterface`, from 0 to 1 and the same either way round, and pass it to a `Rule`. |
| Bring a value to another form | Implement `Normalizer\NormalizerInterface`, UTF-8 in and out. |
| Block a scan another way | Implement `Blocking\BlockingKeyInterface`, such as a phonetic code. |
| Keep the dismissed pairs elsewhere | Implement `Contract\DismissedPairsInterface` and pass it to `DuplicateDetector`. |
| Weigh the fields | Pass your own `Level`s to each `Rule`. |
| Move the verdicts | Pass `Thresholds` to `DuplicateDetector`. |
| Change the bounds | Pass `Limits` to `DuplicateDetector` and `MergePlanner`. |
