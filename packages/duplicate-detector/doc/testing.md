# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. In the monorepo, Infection holds
the package at 100 % of covered mutants.

The fuzz target `compare`, in `tests/Fuzz`, reads any two values and checks that each similarity stays between 0 and 1,
gives the same either way round and 1 for a value with itself, that the score of a comparison is the sum of its weights
and its verdict follows the thresholds, and that a merge plan keeps both records and takes each value from one of them.

The benchmark `DuplicateDetectorBench` measures a scan of 5 000 people blocked by postal code and by e-mail address, and
the candidates of one person among 200.

## Testing code that detects

Build the detector on rules of round weights, so that the scores of a test read easily:

```php
$rule = static fn (string $field): Rule => new Rule($field, new Exact(), [new Level(1.0, 0.8, 0.1), new Level(0.0, 0.1, 0.8)]);
$detector = new DuplicateDetector([$rule('name'), $rule('email')], new Thresholds(6.0, 3.0));

// Each field weighs +3 bits when it agrees, -3 when it does not.
self::assertSame(Verdict::Duplicate, $detector->compare($left, $right)->verdict);
```

`InMemoryDismissedPairs` stands for the application's store.
