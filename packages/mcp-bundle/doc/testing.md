# Testing

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a network or a database:

- the rules, the approvals and the catalogue against tools of `tests/Fixture`, which keep every call they ran;
- the loader through the SDK itself: a `Registry`, its `CallToolHandler` and an in-memory session, so that a refusal
  is checked as the agent receives it — a call that writes refused without approval, then run once approved;
- the caller from the security token of phil/api-keys-bundle, the rate limit on symfony/rate-limiter, the approvals in
  Symfony's `ArrayAdapter` on a mock clock;
- the OAuth caller, and the refusal of a token without the server's scope as the firewall answers it — 403
  `insufficient_scope` with the metadata of RFC 9728 —, on Symfony's `OAuth2ScopeVoter`;
- the page of the approvals rendered by Twig with the bundle's templates and routes, its CSRF check, and its refusal
  of an agent's access token;
- the journal in the trail of phil/audit-bundle, kept in memory;
- the commands with Symfony's `CommandTester`, and the container the bundle builds.

The integration suite, under `tests/Integration`, races identical calls in separate processes on approvals kept in
files: with the lock, the one approval runs one call; without it, the same race runs it more than once, which shows
the test sees the race.

In the monorepo, Infection holds the package at 100 % of covered mutants.
