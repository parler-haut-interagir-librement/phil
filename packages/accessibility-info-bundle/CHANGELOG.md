# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/accessibility-info-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- With `phil/privacy-bundle` 0.6.4 or later installed, `AccessNeedsPrivacy` joins the requests of a person: the export
  of the access needs they declared, for every venue and event, and their erasure. `AccessNeedsVault::everythingOf()`
  and `forget()` do the same in an application without it.

### Changed

- **Break**: `AccessNeedsStore` gains `ofParticipant()`: a store of your own implements it.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

## 0.1.0-alpha - 2026-12-22

### Added

- `PhilAccessibilityInfoBundle`: phil/accessibility-info in Symfony, configured under `phil_accessibility_info`.
- `InfoStore`: the information of each venue or event by its key (`InfoKey`), in the table `phil_accessibility_info`
  through Doctrine DBAL, in the stored form of phil/accessibility-info, or in memory; the table is added to the schema
  of its connection.
- The public page, at `/accessibility-info/{key}` and `/infos-accessibilite/{key}`: the disruptions under way or
  announced first, then each piece CAN-ASC-5.2.1 asks to publish, in English and French, with its schema.org
  description; a map or a photo linked only from an `https://` address or a path of the site.
- The organiser page, at `/accessibility-info/{key}/organizer`, behind a role or a voter on the key: the gaps, each with
  its subclause of the standard, and the declared needs counted and set against the offers (`OrganizerReport`,
  `NeedTally`); never cached.
- `AccessNeeds` and `AccessNeedsVault`: the needs a participant declares — features, a support person, a note —,
  sealed by Symfony KeyManagement (`KeyManagementSealer`) and bound to the key and the participant, in the table
  `phil_accessibility_info_access_need`; the container build fails when no way to seal them is named.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
