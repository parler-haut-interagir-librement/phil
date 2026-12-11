# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database server or a network, on the stores in memory,
the Doctrine stores on SQLite in memory, and a `MockClock`. In the monorepo, Infection holds the package at 100 % of covered mutants.

## Fuzzing and benchmark

The fuzz target `matchmaking-query` hands the area and the wanted choice of a search form any string: each is read or
refused with `InvalidListing`, an area read admits the listings of that area whatever their case and never an online
one unless asked. The fuzz target `matchmaking-contact-code` hands `ContactCodeSigner::verify()` any string as a
scanned code: it is refused with `InvalidContactCode`, or read only when it is exactly the address its offer signs. `phil-dev
fuzz` runs both.

The benchmark `MatchmakingBench` measures one search over a thousand visible listings of one area.

## Testing code that uses the bundle

Set `store: memory` in the test environment, and give `BlockList` and `MemberAges` services of your own; with
`response_time: true`, a `ResponseTimeOptIns` too. With
`participation: guardian_consent`, give a `GuardianConsent` on the stores in memory of `phil/guardian-consent`.
