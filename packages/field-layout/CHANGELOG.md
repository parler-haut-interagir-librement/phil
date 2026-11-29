# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/field-layout` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-11-29

### Added

- `FieldLayout`, `Tab` and `Placement`: the declared layout of an edit form — tabs, placements with a handle, a width
  in quarters (`Width`), a label, instructions, a tip and a warning of their own, a field placed twice under two
  handles —, bounded to 50 tabs, 50 context variables and 500 placements; `Tab::rows()` puts the placements in rows of
  four quarters.
- Conditions to show and to edit a placement, rules of the JsonLogic subset of `phil/form-logic`, reading only the handles
  placed before them and the declared context variables; `FieldLayout::visibility()` and `editability()` give them to
  the browser, and `FieldLayout::check()` checks them against the field types.
- `FieldSet`: placements imported under a prefix, their handles and the handles their conditions read renamed.
- `ArrayLayoutReader`: the layout read from its definition as arrays, as a YAML or JSON file gives it, refusing any
  unknown key; `FieldLayout::toArray()` writes it back.
- `AttributeLayoutReader`, with `#[LayoutTab]` and `#[Place]`: the layout declared on a class and its properties.
- `LayoutJudge`, `Decision` and `PlacementState`: the server's decision on a submission — a hidden placement neither
  validated nor written unless always saved, a read-only placement keeping its stored value, nothing written that is
  not validated.
- `InvalidLayout`, under `FieldLayoutExceptionInterface`, naming the placement it concerns.
- The fuzz target of the definition reader, and the benchmark of reading and judging five hundred placements.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
