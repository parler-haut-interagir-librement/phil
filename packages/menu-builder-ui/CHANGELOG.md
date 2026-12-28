# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/menu-builder-ui` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row. See [Upgrading from 0.1](doc/storage.md#upgrading-from-01). On
PostgreSQL, there is nothing to run.

### Security

- On MySQL and MariaDB, saving the menu `main` no longer replaces the menu `Main`, nor shows it in its place: the column
  of the names set no collation, so that it folded case. `BinaryKeysListener`, declared in `config/services.php`, gives
  it `utf8mb4_bin`.

## 0.1.0-alpha - 2026-12-26

### Added

- `StoredMenu`: a menu of `phil/menu-bundle` the team of the site edits, with its number of levels and its default.
- `MenuOutline`: the entries of a menu, flat or nested, and their moves — up, down, under the entry above, out — with
  everything they hold.
- `DestinationProvider` and `FixedDestinations`: the places an entry may lead to. No address is typed in the editor.
- `MenuEditor`: opens a menu, saves it whole in one transaction, refuses a save over someone else's, and puts it back to
  its default.
- `MenuSaved` and `MenuReset`, dispatched after the transaction.
- The list of the menus and the editor, usable without JavaScript, with a preview in each language and their English and
  French texts.
- The Stimulus controller: entries moved by dragging, by the arrow keys or by their buttons, each move announced.
- `MenuAccess`: who may edit each menu, `ROLE_ADMIN` by default.
- The table `phil_menu_outline`.
- When a provider of destinations fails, or the stored menu cannot be read, the public pages show the default menu and an
  error is logged.
