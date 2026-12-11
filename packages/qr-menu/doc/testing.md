# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. It writes each menu and reads it
back, and checks each refusal with its place. In the monorepo, Infection holds the package at 100 % of covered
mutants.

The fuzz target `qr-menu-json`, in `tests/Fuzz`, reads any bytes as a stored menu and verifies that they are refused
with `InvalidMenu`, or read into a menu whose writing reads back to the same writing, and which the page and the
JSON-LD render.

## Testing code that uses a menu

Build the menu in the test with the constructors, or read it with `MenuJson::decode()`, and compare what
`MenuJson::encode()` writes. Pass `Spot::create()` a seeded randomizer, such as `new Randomizer(new Mt19937(1))`,
so that the token it draws is the same at each run.
