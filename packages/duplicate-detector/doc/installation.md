# Installation

```sh
composer require phil/duplicate-detector
```

The package needs PHP 8.5 or later with `ext-intl` and `ext-mbstring`.

## Building the detector

`DuplicateDetector` takes its rules, then, optionally, the thresholds of its verdicts, the blocking keys of a scan, the
store of the dismissed pairs and the bounds:

```php
use Phil\DuplicateDetector\Blocking\FieldValue;
use Phil\DuplicateDetector\DuplicateDetector;
use Phil\DuplicateDetector\Limits;
use Phil\DuplicateDetector\Normalizer\Casefold;
use Phil\DuplicateDetector\Thresholds;

$detector = new DuplicateDetector(
    $rules,
    new Thresholds(duplicate: 12.0, review: 4.0),
    [new FieldValue('postal', [new Casefold()])],
    $dismissedPairs,
    new Limits(blockSize: 300),
);
```

The detector keeps nothing between calls, so one instance serves every request of a worker. `MergePlanner` takes only
the bounds.
