# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/almanac-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

### Added

- `eclipses.visible_from`, the region of the site, names of `places`; `eclipses.only_visible`, which leaves out the
  eclipses the region does not see; `eclipses.region`, its name. By default every eclipse is shown, as before.
- `almanac_eclipse_view()` and `almanac_eclipse_mention()` in Twig, for an eclipse or a date of the almanac: what the
  region sees and when, and the sentence that says it, in English and in French. `Application\LocalEclipses`, their
  service.

### Changed

- Requires `phil/almanac` 0.3, the minor version its main branch opens, which computes where an eclipse is seen from, and
  `symfony/translation-contracts`.

## 0.2.2-alpha - 2026-12-22

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.1-alpha - 2026-12-16

### Changed

- The development requirements ask for the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, …).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.
- Requires `phil/almanac` 0.2, the minor version published on 2026-12-08, and no earlier one.

### Security

- Requires `symfony/form`, `symfony/http-kernel` and `symfony/validator` 8.2.2: the security releases of Symfony of
  2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/form` `CVE-2026-151734` and `CVE-2026-149616`; `symfony/http-kernel` `CVE-2026-149617` (high),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and
  `CVE-2026-151743`; `symfony/validator` `CVE-2026-151738` (high).

## 0.2.0-alpha - 2026-11-20

The key of a stored date compares byte by byte on MySQL and MariaDB. See
[Upgrading from 0.1](doc/stored-dates.md#upgrading-from-01).

### Added

- `Infrastructure\Doctrine\BinaryKeysListener`, on the ORM's `loadClassMetadata` event and registered with
  `database: true`, and its `FIELDS`: the fields that compare byte by byte on MySQL and MariaDB.

### Changed

- On MySQL and MariaDB, `date_key` of `phil_almanac_date` takes the `utf8mb4` character set and the `utf8mb4_bin`
  collation in the schema the ORM generates, through `Infrastructure\Doctrine\BinaryKeysListener`. PostgreSQL and
  SQLite keep their default, which compares bytes already. The migration, which `doctrine:migrations:diff` writes:

  ```sql
  -- MySQL and MariaDB
  ALTER TABLE phil_almanac_date MODIFY date_key VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
  -- PostgreSQL and SQLite: nothing to run.
  ```

  Apply it with `doctrine:migrations:migrate`, or run the statement by hand on MySQL and MariaDB; see the
  [upgrade guide](doc/stored-dates.md#upgrading-from-01).

### Security

- Under the default case-insensitive collation of MySQL and MariaDB, a row written `Harvest` or `harvést` outside the
  bundle was found for the date `harvest`, which then took its rules, and stopped `harvest` from being saved.

## 0.1.0-alpha - 2026-11-12

### Added

- `Domain\Model\StoredDate` on `phil_almanac_date`, the port `StoredDateRepository` and `DoctrineStoredDateRepository`,
  which reads the table once until a date is saved or removed through it, or `reset()` — tagged `kernel.reset` — is
  called.
- `Application\ConfiguredDates`, `Definitions`, `AlmanacFactory` and the service `Phil\Almanac\Almanac`, built when
  asked for; `DateDraft`.
- `PhilAlmanacBundle`, extension alias `phil_almanac`: `timezone`, `database` and `dates` — title, rule, until, days,
  all day, tags —, each date read when the container is built, its key kept as written; `eclipses`, which declares
  `solar-eclipse` and `lunar-eclipse` at their instant; `places`, by latitude, longitude and time zone, and the
  service `Application\Places`.
- The Twig function `almanac_dates`, which takes any `DateTimeInterface` for its bounds; `sun_times` and
  `almanac_eclipses`, of `Infrastructure\Twig\SkyExtension`.
- `StoredDateType` and its tags transformer, which keeps each tag once; validation messages in English and French.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
