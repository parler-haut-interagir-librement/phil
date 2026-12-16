# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network, on the counter store in memory and
Symfony's `MockClock`. In the monorepo, Infection holds the package at 100 % of covered mutants; the two mutants
`phil-dev.php` names are equivalent, and `CeilingTest`, which fills each list to its default bound, covers nothing so
that it never slows a mutant down.

Three fuzz targets, run by `phil-dev fuzz`, read any bytes: `ip-range-list` reads a list of IP ranges and checks that
every address alone on a line is found in it; `domain-list` reads a list of domains and checks that each covers its
subdomains; `submission` builds an order from the bytes and assesses it with every built-in signal, checking the
bounds of the score and that no finding holds the email or IP address.

## Testing code that assesses

Build the assessor on `InMemoryCounterStore` and a `MockClock`, so the windows of the velocity signals are fixed, and
on a logger that keeps what it is given, to read the warnings of observation:

```php
$clock = new MockClock('2026-12-04 10:00:00');
$assessor = new FraudAssessor([
    new Velocity(VelocityKey::Email, new Digester(str_repeat('k', 32)), new InMemoryCounterStore($clock), 1, 60, 50),
], Policy::of(review: 50, hold: 50));

$assessor->assess(Submission::signUp(email: 'ana@example.org'));
$second = $assessor->assess(Submission::signUp(email: 'Ana+again@example.org'));

self::assertSame(Decision::Hold, $second->decision);
$clock->sleep(60);
self::assertSame(Decision::Accept, $assessor->assess(Submission::signUp(email: 'ana@example.org'))->decision);
```
