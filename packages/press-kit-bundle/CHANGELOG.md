# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/press-kit-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Changed

- Refuses `phil/share-links` before 0.2, its security release, by a `conflict`.
- Requires `phil/media-bundle` 0.9, whose storages tell a failure from a missing file.

### Fixed

- A press kit is no longer made without its files while the media storage fails: the failure is reported.

## 0.1.0-alpha - 2026-12-26

### Added

- Composer refuses the versions with a known vulnerability through `config.policy`, in place of
  `roave/security-advisories`, which no longer installs on a PHP release behind its security floor.
- `NewsArticles` and `ShownPressKit::newsArticles()`: the releases shown, as schema.org `NewsArticle` items in one
  JSON-LD graph that `kit.html.twig` writes after them; escaped so that no release can close its script element, and
  never a release under embargo.
- `PressKit`, a press kit found by its key: a fact sheet of `Fact`, a description and its history, features, the
  logos of `Logo` for each `LogoVariant` with the rules of their use, the photos of `Photo`, the biographies of
  `Biography`, the press releases of `PressRelease`, the quotes of `Quote`, awards, the links of `Link` and a press
  contact; every text trimmed, checked and bounded, a hundred items per list at most, `InvalidPressKit` otherwise.
- The language of the texts of a kit, optional: marked with `lang` on the page and in the JSON-LD.
- `PressRelease` keeps its date with its offset and its embargo in UTC, to the second; `isOut()` says whether it may be read.
- `PressKits`: a kit shown only once published, its releases only once out of embargo, the newest first; a medium
  only when a published kit names it; `erasePerson()` removes the biographies of a person from every kit.
- `PressKitArchive`: the whole kit in one ZIP file, `press-kit.md`, the releases, the logos, the photos and the
  portraits, one file at a time in memory, refused with `ArchiveFailed` past the size allowed; `PressKitText` writes its Markdown, with the headings
  the application gives.
- `DbalPressKitStore` in the table `<prefix>kit`, added to the schema of the ORM by `PressKitSchemaListener`;
  `InMemoryPressKitStore` for tests.
- `MediaLibraryKitFiles`: the files of `phil/media-bundle`, as the public is served them, and `KitMedium`, their size,
  credit and license, written beside each file on the page and in `press-kit.md`.
- `PressKitController` and `config/routes.php`: the page of a kit, its archive and the files of its media, 404 for a
  kit not published or a medium it does not name; an image shown, any other file downloaded under a policy that runs
  nothing.
- The templates `@PhilPressKit/page.html.twig` and `@PhilPressKit/kit.html.twig`, and the domain `phil_press_kit` in
  English and French.
- The configuration `phil_press_kit`: store, connection, table prefix, template, size and headings of the archive.
- The Flex recipe `recipe/0.1`, with the routes under `/press`.
- The fuzz target `press-kit-document`, on the reading of a stored kit.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
