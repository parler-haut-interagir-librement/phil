# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/credits` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-12-26

### Added

- `Credits`: the credits of a work, always valid and immutable — groups of contributors in order, the works it uses, its
  rights and how it was made.
- `Relator`: 97 roles of the MARC vocabulary, in English and in French; `Role::named()` for the others, with the nearest
  code when there is one. `EditorialDirector` is « Direction éditoriale générale » in French, above `Editor`, « Direction
  éditoriale ».
- `withoutContributor()`: the credits without a person who asks to be removed.
- `StandardGroup`: the usual headings of a credits page, translated; any other heading in its own words.
- `Attribution`: a work of someone else, its credit line apart from the terms of its reuse; `attributionsToConfirm()`
  finds those nobody has checked.
- `Rights` and `License`: reserved, licensed, used with permission, in the public domain or to confirm; the addresses of
  the Creative Commons licences and of CC0.
- `HtmlCredits`: the accessible page, with the language of each text and a heading level to choose.
- `EpubCredits`, `PdfCredits` and `SchemaOrgCredits`: the creators and contributors of an EPUB, the author of a PDF and
  the schema.org properties of the page.
- `TranslatorCredits`: the people `phil/translation-bundle` thanks, as a group of the credits.
- `CreditsJson`: the stored form, strict, each error with its place; 16 MiB at most.
- Names and texts are kept in the Unicode NFC form: an accent typed in one or two characters makes one name.
- `Terms`: the words of the page in English and in French; another language is built with its own.
