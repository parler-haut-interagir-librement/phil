# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/locale-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles. Until the package is launched
publicly, split to its public repository, this file keeps one "Added" section that describes the current state.

## Unreleased

The next version is 0.1.0-alpha.

### Added

- `phil_locale.sources`: where the language of a request is read, in order — the route, the host, `ui_locales`, the
  visitor's choice, their account, the browser, or a `LocaleSource` of the application.
- `SiteLocales`: the locales the site serves, and the closest one to a language tag, by the parent locales and the scripts
  of CLDR. A regional variant answers for another only when `accepts` says so.
- `formats`: the locale of the dates and numbers, apart from the language of the texts, chosen by the region of the
  visitor.
- `phil_locale_switcher()` and `phil_locale_links()`: the page in each language, with its query, on the host of the
  language when each has its own. `LocalizedRouteParameters` translates a slug. The links and buttons are those of
  `phil/ux-kit-bundle`.
- `phil_locale_offer()`: asks a visitor for a language when the site has none of those they asked for, rather than give
  the default one without a word. The question is written in each language of the site.
- `phil_locale_alternates()`: the `hreflang` of each version of a page, the same list on all of them, with the address
  without a language, named by `x_default`, as `x-default`.
- `POST /locale/choose`: keeps the choice in a cookie and on the account, in the table `phil_locale_account`, and
  dispatches `LocaleChosen`; a listener that fails is logged. `entity_manager` names the entity manager of the table.
- `Vary` names the headers the language of a page depended on, and none when its address says it. The page of someone
  signed in whose account was asked is private.
- The export and the erasure of an account's language through `phil/privacy-bundle`.
- The documentation in `doc/`, one file per topic, indexed by the README, and its French mirror.
