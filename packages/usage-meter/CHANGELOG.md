# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/usage-meter` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row; it stops if two subjects or two keys differ by final spaces only.
Subjects that shared a counter are apart from then on. See [Upgrading from 0.1](doc/storage.md#upgrading-from-01). On
PostgreSQL, there is nothing to run.

### Security

- On MySQL and MariaDB, what `ann` uses is no longer counted on `Ann`: the tables set no collation, so that they folded
  case and accents, two accounts shared one counter and one quota, and a use under an idempotency key the other had used
  was not counted. The subjects, the meters and the keys take the `utf8mb4_bin` collation.
- A subject or a key that differs from another by final spaces only, which `utf8mb4_bin` ignores, is never counted on
  it, read nor given back for it: `consume()` and `record()` throw `InvalidUsage` for the second of the two on MySQL and
  MariaDB.
- The counters and the idempotency keys of one subject can be erased: only `purge()` removed them, by date, and they
  kept the identifier of a person whose data had been erased. `UsageMeter::forget()` erases everything counted for a
  subject, for an account that is closed; `UsageMeter::forgetEnded()` erases what no longer counts and keeps the rest
  until its window ends, so that an account still open never gets its quota back by an erasure. **Breaking**:
  `UsageStore` has a method more, `forget()`, which a store of your own implements.
- Refuses `phil/commerce-subscription-bundle` before 0.6: on MySQL and MariaDB, the subscription of `Ann` was found
  for `ann`. Run its migration on MySQL and MariaDB.

## 0.1.1-alpha - 2026-12-26

### Changed

- The development requirements accept `phil/commerce-subscription-bundle` 0.3, the minor version of its main branch and
  no earlier one, so that the package installs on its own beside that bundle.
- The development requirements ask for the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6).
- The development requirements take `phil/money` 0.2, the minor version published on 2026-12-15, and no earlier one.
- The development requirements take `phil/commerce-subscription-bundle` 0.4, the minor version released with it, and no
  earlier one.

### Security

- Refuses `phil/commerce-subscription-bundle` before 0.5.0-alpha when installed: the earlier versions moved a gift of
  several periods to a higher tier for the price of one.

## 0.1.0-alpha - 2026-11-20

### Added

- `Limit`: a whole number from zero or no limit, `allows()`, `remaining()`, `orHigher()`, and `parse()` of
  `unlimited` or decimal digits.
- `Meter`, a name, a period policy and a default limit; `Meters`, the meters of an application by name.
- `PeriodPolicy` and `Window`: the stretch of time a quota covers at a moment, and the counter that receives what is
  counted then.
- `CalendarPeriod` and `CalendarUnit`: days, ISO weeks, months and years from local midnight in a time zone.
- `BillingCycle`: periods of 1 to 120 months counted from an anchor, the subject's own when it has one, an anchor on
  the 29th to 31st falling on the last day of shorter months.
- `RollingWindow`: the last so many seconds in 1 to 1440 buckets aligned on the Unix epoch.
- `UsageStore`, `Counter` and `Increment`: atomic increments under a ceiling, idempotency keys per subject and meter,
  refunds of what a key counted, bounded by it and idempotent, totals over a range of counters, and the purge of
  counters that no window counts any more.
- `LimitProvider`, `LimitChain` and `AnchorProvider`, the application's ports for limits and anchors.
- `UsageMeter`: `consume()` before an action, refused by `QuotaExceeded` when it would pass the quota, `record()`
  after it, never refused, both idempotent by key; `refund()` of what a key counted when its action failed;
  `usage()`, `allows()`, `limit()` and `purge()`; `Usage`, with
  `remaining()`, `allows()`, `isExceeded()` and whether an answer was replayed.
- `InMemoryUsageStore`, the counters of one process.
- `Dbal\DbalUsageStore`: the counters and keys in two tables of a Doctrine DBAL connection on PostgreSQL, MySQL,
  MariaDB or SQLite, an increment in one transaction around a conditional `UPDATE`, a refund in one transaction
  around the key's row read `FOR UPDATE`, the tables added to a schema by
  `configureSchema()`; `Dbal\UsageSchemaListener` adds them to the schema the ORM generates.
- `Subscription\FeatureLimits`: limits written `usage:<meter>:<limit>` in features, the most generous winning, read
  from `phil/commerce-subscription-bundle` by `fromSubscriptions()`.
- `UsageMeterException`, implemented by `InvalidUsage`, `UnknownMeter` and `QuotaExceeded`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
