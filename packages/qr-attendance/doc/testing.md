# Testing

## The package's tests

The tests are PHPUnit tests in `tests/Unit`, run from the root of the monorepo with `composer test`, or on their own:

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

They run without a kernel, a database or a network, on the in-memory ledger of phil/checkin and a frozen clock. They
check the bytes of a ticket payload and the text of a room code against their documented forms, every alteration of a
code refused, the windows of a room code to the second, and the scans through the check-in desk. In the monorepo,
Infection holds the package at 100 % of covered mutants.

## The fuzz targets

Two fuzz targets run under `composer fuzz`:

- `ticket` reads any bytes as a ticket payload, which reads nothing or a credential that writes back to the same
  bytes, and as a ticket code, which the resolver never reads, as nobody signed it;
- `room-code` reads any text as a room code, always invalid, and the current code with any text appended, invalid
  too.

Their seeds are in `tests/Fuzz/corpus`.

## The benchmark

`tests/Benchmark/QrAttendanceBench` signs a ticket, reads one against a revocation list of 10 000 entries, and writes
and reads a room code:

```sh
composer bench -- packages/qr-attendance/tests/Benchmark
```

On a laptop, a ticket is signed in about 25 microseconds and read in about 60, and a room code is written or read in
about 5.
