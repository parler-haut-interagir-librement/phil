# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network; the tests of `FileKeyRingStore`
write in a temporary directory. In the monorepo, Infection holds the package at 100 % of covered mutants.

The fuzz target `key-ring-document`, in `tests/Fuzz`, reads any input as a stored document and checks that it is refused
with `InvalidKeyRing` alone, or written back the same, with its rules kept and each verifying key accepted.

The benchmark `KeyRingBench` measures, on a ring of 32 keys, a signature, a verification under the current key and under
the oldest, the 32 hashes of a lookup and the reading of the document.

## Testing code that rotates

Give `Rotator` a clock that moves only when the test says so, the in-memory store and a generator whose materials the
test can name:

```php
$rotator = new Rotator(new Inventory($definition), new InMemoryKeyRingStore(), $clock);
$rotator->initialize('app');
$rotator->create('app');
$rotator->stage('app');

$clock->advance('+10 minutes'); // the propagation delay
self::assertSame(2, $rotator->promote('app')->current()->version);
```

Build a `KeyRing` by hand, from `Key::current()` and `Key::pending()`, to test code that signs.
