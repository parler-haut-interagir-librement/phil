# Testing

The bundle's tests run from the PHIL monorepo:

```sh
vendor/bin/phpunit packages/secrets-rotation-bundle/tests
```

`tests/Unit` covers the inventory built from the configuration, the directory of the rings, `KeyRings`, the advancer
and its logs, the schedule and the four commands, on rings kept in memory and a clock the tests move; each test that
prints or logs checks that no material of the rings appears, raw, in hexadecimal or in base64. `tests/Functional`
boots an application with FrameworkBundle, runs the commands from its console over rings kept in files, and reads them
back through `KeyRings`.

## Testing code that reads a key ring

Give the bundle a store in memory, and initialize the ring in the test:

```yaml
# config/packages/test/phil_secrets_rotation.yaml
phil_secrets_rotation:
    store: Phil\SecretsRotation\Store\InMemoryKeyRingStore

services:
    Phil\SecretsRotation\Store\InMemoryKeyRingStore:
        public: true
```

```php
$rotator = static::getContainer()->get(Phil\SecretsRotation\Rotator::class);
$rotator->initialize('signed-links');
```

A test that needs a known key saves a ring of its own, `KeyRing::initial('signed-links', Key::current(1, $material,
$now))`, in the store.
