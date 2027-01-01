# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/translation-ui` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Changed

- Accepts `phil/translation-memory` 0.4, the minor version its main branch opens, as well as 0.3: the prices, currencies
  and percentages that differ from the source are reported with the other checks.

## 0.1.0-alpha - 2026-12-29

### Added

- `DocumentProvider` and `SiteDocument`: the contents of the application to translate.
- The list of the contents with how far each language stands, and one content with up to three languages side by side.
- The page of one text: the translation, the other languages, the glossary, the memory and the checks. A decision made on
  a text that changed since it was shown is refused.
- The preview of a content, with the text highlighted and a link beside each text.
- `ReviewQueue`: the texts waiting for someone in a language, from every content. Texts read in another language than the
  one asked for have their list, and so do those left the same as their source; a text kept the same on purpose is told
  apart.
- `PublicationReport`: the contents not wholly readable in a language, before they are published. It gives no legal opinion.
- The messages of the site, translated on the same pages: `phil:translation-ui:import-messages` and
  `phil:translation-ui:export-messages` read and write their catalogue files.
- `PluralPreview`: what a message gives for chosen numbers, decimals and 1.0 included.
- The links to the translations on the pages of the site, for whoever asked for them only, and `PageTranslations`.
  The fragments cached by Twig are drawn again for that person, and `PageModeCache` does the same for your own cache.
  Removing the invisible characters around a text never makes an address, a tag or a style that was not checked, and the
  brackets of an attribute stay escaped, in a `<noscript>` too. The time it takes follows the length of the text, however
  many of these characters someone writes.
- `SegmentChanged`, dispatched after each change. A listener that fails is logged, and the change stays.
- The pages drawn with the recipes of `phil/ux-kit-bundle`, with their texts in English and in French.
- The Flex recipe `recipe/0.1`: the configuration and the routes, commented until the application has its
  `TranslationPolicy`.
