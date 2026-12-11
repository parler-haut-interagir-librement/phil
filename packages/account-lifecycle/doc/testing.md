# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. In the monorepo, Infection holds
the package at 100 % of covered mutants.

The fuzz target `keep-alive-token`, in `tests/Fuzz`, reads any input as a token and checks that it is refused with
null alone, or read as the very token signed for its claim; it also signs any input as an account identifier and reads
it back the same, or refuses it with `InvalidAccount` alone.

The benchmark `LifecycleBench` measures the decision on an active account, the decision on an account warned under a
policy of 8 reminders, and the verification of a token signed under the last of 32 keys.

## Testing code that uses the lifecycle

`Lifecycle::decide()` needs no port: give it a snapshot, a state and a moment.

```php
$lifecycle = new Lifecycle();
$account = new AccountSnapshot('member-1', new DateTimeImmutable('2024-01-01'), verifiedContact: true);

$decision = $lifecycle->decide($account, null, false, new DateTimeImmutable('2026-12-04'));
$decision->action;           // Action::Warn
$decision->state?->eraseAt;  // sixty days later
```

To test the runner, give it a clock that moves only when the test says so, `InMemoryLifecycleStateStore`, and ports
that record what they are asked.
