# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. It checks the form of the
tokens, resources and links, expiry and revocation at their edges, the order of the refusals, passwords, subtrees and
containers turned off, the counting of visits by day in UTC, the fingerprint and the alert past a threshold. In the
monorepo, Infection holds the package at 100 % of covered mutants.

The package reads untrusted bytes: the token of an address, a password, a resource identifier. Its fuzz target,
`share-links-tokens`, checks that any of them is refused without an error, or opens only its own link:

```sh
vendor/bin/phil-dev fuzz share-links-tokens
```

## Testing code that uses the links

Use `InMemoryShareLinkStore`, `InMemoryVisitStore` and `InMemoryDailySalts`, and pass every moment explicitly: no
method reads the clock. `passwordOptions: ['cost' => 4]` keeps the hashing of passwords fast in tests.
