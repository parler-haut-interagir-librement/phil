# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/menu-builder-ui` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.0-alpha.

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
