# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The tests in `tests/Unit` run without a kernel, a database or a network. Those in `tests/Functional` make the services
of [In a Symfony application](symfony.md); those in `tests/Integration` open a TLS connection to a server on the same
machine, and run the [registry](registry.md) on MySQL and PostgreSQL when `PHIL_TEST_MYSQL_URL` and
`PHIL_TEST_POSTGRESQL_URL` name them. All make their own certificates and keys: none is Apple's or Google's, and neither
is ever called.

## Testing your registry

`Phil\WalletPasses\Test\PassRegistryContract` is a PHPUnit test case. Extend it, give it an empty registry, and record a
pass and a change as your application does:

```php
use Phil\WalletPasses\Apple\PassRegistry;
use Phil\WalletPasses\Test\PassRegistryContract;

final class DatabasePassRegistryTest extends PassRegistryContract
{
    protected function createRegistry(): PassRegistry
    {
        // An empty registry.
    }

    protected function addPass(PassRegistry $registry, string $passType, string $serial, string $tokenKey): void
    {
        // Insert the pass.
    }

    protected function changePass(PassRegistry $registry, string $passType, string $serial): void
    {
        // Move its change number forward.
    }
}
```

For the rest of your tests, `Phil\WalletPasses\Memory\InMemoryPassRegistry` keeps everything in memory.

## On real phones

No test replaces it. With your certificate and your Google account in demo mode, add a ticket on an iPhone and on an
Android phone, change its time, cancel it, and read it with VoiceOver and TalkBack. What only that shows:

- that the certificate, the team and the intermediate Apple gave you are accepted, and the pass opens;
- that Apple's push service takes the notification, and the phone then asks for the new version;
- that Google accepts the class, the object and the link, and that a single person can keep the pass;
- how many fields fit, and how your images look.
