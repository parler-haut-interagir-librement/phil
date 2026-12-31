# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/migration-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- The announcements of a failed run wait in the database that is migrated. An application keeps them elsewhere with its own
  `Phil\Migration\Contract\PendingAnnouncements`.
- The documentation says why a migration that creates, changes or drops a table on MySQL declares that it is not
  transactional ([Changing a table on MySQL](doc/migrations.md#changing-a-table-on-mysql)).

### Changed

- Requires `phil/migration` 0.2 and `doctrine/dbal` 4.6.

### Fixed

- A `doctrine:migrations:migrate` that fails no longer announces anything: the one that succeeds announces the migrations of
  both, once.

## 0.1.4-alpha - 2026-12-31

### Changed

- The announcements go straight to the transports of `framework.notifier.chatter_transports`: they no longer follow
  `framework.notifier.message_bus`, the Messenger routing of `ChatMessage` or a service that decorates the chatter. An
  application that needs one of them replaces `Phil\Migration\Publisher`.
- The installation tells how to try again when the service answers 429, too many requests
  ([When the service asks to slow down](doc/installation.md#when-the-service-asks-to-slow-down)).

### Fixed

- The announcements are sent when the default bus has the `doctrine_transaction` middleware and a migration changed a
  table: MySQL had then closed the transaction, and the bus refused every message.
- Requires `phil/migration` 0.1.3-alpha: a refused message no longer loses the next ones of its channel, and the log says
  how many are missing.

## 0.1.3-alpha - 2026-12-29

### Changed

- The development requirements ask for the latest minor of each dependency (`doctrine/dbal` 4.6,
  `doctrine/doctrine-bundle` 3.4).

### Fixed

- Requires `phil/migration` 0.1.2-alpha: a channel in `fr_CA` tells the notes and the news written in `fr` alone, and is
  no longer silent. Beside a channel in `fr` on the same transport, it tells them a second time: keep one of the two.

## 0.1.2-alpha - 2026-11-18

A note that several migrations of a run bring is announced once on each channel.
See [A migration that announces](doc/migrations.md#a-migration-that-announces).

### Fixed

- A note that two migrations of one `doctrine:migrations:migrate` bring, such as `* Libraries updated.` added by a
  helper of the application, is announced once on each channel, where it first comes, instead of twice. It requires
  `phil/migration` `^0.1.1@dev`, which gives each note, and each piece of news, of a run once.

## 0.1.1-alpha - 2026-11-14

### Fixed

- The bundle installs beside DoctrineMigrationsBundle 4.0, the version a Symfony 8.2 application gets: it requires
  `doctrine/doctrine-migrations-bundle` `^4.0`. Of the 3.x versions, only 3.7.0 accepted Symfony 8, and only because
  it did not declare its dependency on `symfony/http-kernel`.
- The migrations of the container, with `enable_service_migrations`, get the announcements: each `Announcing` one
  tagged `doctrine_migrations.migration` is given them through `announceWith()` as it is built, instead of failing
  with `AnnouncementsMissing`.
- The migration factory and the migrator are decorated after the other decorators of the same service, with the
  priority `-1`, so that what the factory of the service migrations returns gets the announcements too.

## 0.1.0-alpha - 2026-11-11

### Added

- `PhilMigrationBundle` and the `phil_migration` configuration: channels by name with `transport`, `locale`,
  `content`, `title`, `continued`, `heading`, `link` and `max_length`.
- `AnnouncementServices`: the announcements, and, with channels, the announcer and `ChatterPublisher` on the chatter.
- `AnnouncingMigrationsPass`: the migration factory and the migrator of DoctrineMigrationsBundle wrapped, or the
  ones the application gave in `doctrine_migrations.services` decorated.
- The documentation in `doc/`, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
