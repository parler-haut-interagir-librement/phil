# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/reactions-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.1-alpha.

### Changed

- The development requirements accept `phil/media-bundle` 0.9, the minor version its main branch opens, as well as 0.8.

## 0.4.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row; it stops if two of them differ by final spaces only. See
[Upgrading from 0.3](doc/installation.md#upgrading-from-03). On PostgreSQL, there is nothing to run.

### Security

- On MySQL and MariaDB, `ann` reacts after `Ann`, and no longer reads, exports nor erases the reactions of `Ann`; the
  counters of the content `page:A` are no longer mixed with those of `page:a`: these columns set no collation, so that
  they folded case and accents. `BinaryKeysListener` gives them `utf8mb4_bin`.
- What is of a member or on a content is never read nor removed under an identifier that differs by final spaces only,
  which `utf8mb4_bin` ignores: the reaction of the second of the two is refused by `AlreadyReacted`.

## 0.3.0-alpha - 2026-12-26

### Changed

- **Break.** The bundle requires `phil/ux-kit-bundle` 0.11, whose bundle is to be registered, and names the recipes with
  its `phil_ux_kit()`. The option `phil_reactions.kit_subdirectory`, the class `KitComponents` and
  the method `kit()` of the component are gone: write `phil_ux_kit.components.subdirectory` in place of the option, and
  `phil_ux_kit()` in place of `this.kit()` in a template that replaces one of the bundle.
- The recipes the templates call are declared in `composer.json`: the kit logs those the application has not installed,
  with the commands that install them.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- SecurityBundle is found when it is registered, whatever the order of the bundles. With `phil_reactions.access` left to
  `null`, its voters are asked: reacting was refused to everyone. `TokenCurrentMember` named in `current_member` is
  registered: the container stopped on a service that did not exist. After the upgrade, an application with
  SecurityBundle that left `current_member` unset names it, as [The member](doc/installation.md#the-member) says: the
  container is not built without it.

### Security

- Refuses `phil/media-bundle` before 0.8.0-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.

## 0.2.0-alpha - 2026-12-22

### Added

- `user_blocks` names the `UserBlocks` service of `phil/user-blocks`, and `content_authors` the `ContentAuthors` that
  gives the author of each content: a member no longer reacts to the content of a member who blocks them, or whom they
  block, refused like any other refusal of the access. The port is `Application\Contract\ReactionInteractions`, the
  access alone deciding through `AllReactions` without it.

### Changed

- The development requirements take `phil/media-bundle` 0.7 and `phil/settings-bundle` 0.4, the minor versions published
  on 2026-12-18, and no earlier ones.

### Removed

- The Shadcn kit is no longer supported: `phil/ux-kit-shadcn` leaves the development requirements and the suggestions,
  and the recipes are tested with `phil/ux-kit-bundle` only.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.5-alpha - 2026-12-18

### Changed

- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.

### Security

- Requires `symfony/ux-twig-component` 3.9.1: the security release of Symfony UX of 2026-12-16 pairs it with the patched
  `symfony/ux-live-component`, which requires it, and earlier versions are no longer accepted.
  `symfony/ux-twig-component` has no advisory of its own; the advisories of `symfony/ux-live-component` it goes with:
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` and
  `CVE-2026-153407`.
- Refuses `symfony/security-core` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.
- The README and the page of the component show `PhilReactions` in a loop with a `key`, the identifier of its content:
  without it, a parent Live Component names each child by its position, the identifier the checksum of its props is
  bound to since `symfony/ux-live-component` 3.9.1 (`CVE-2026-152722`), and a position holds another content once the
  list changes.

## 0.1.4-alpha - 2026-12-16

### Changed

- The development requirements accept `phil/settings-bundle` 0.3, the minor version its main branch opens, as well as
  0.2.
- The development requirements accept `phil/media-bundle` 0.6, the minor version its main branch opens, as well as
  0.4 and 0.5.
- The development requirements take `phil/privacy-bundle` 0.6, the minor version published on 2026-12-11, and no earlier
  one.

### Security

- Requires `symfony/http-foundation` and `symfony/routing` 8.2.2 and `symfony/ux-live-component` 3.9.1: the security
  releases of Symfony and Symfony UX of 2026-12-16 fix the advisories on the earlier versions, which are no longer
  accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high),
  `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and
  `CVE-2026-150267`; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`;
  `symfony/ux-live-component` `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`,
  `CVE-2026-152733`, `CVE-2026-152734` and `CVE-2026-153407`.

## 0.1.3-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/stimulus-bundle`, `symfony/ux-live-component`, `symfony/ux-twig-component`), for its
  hardening of the requests the components answer; earlier versions are no longer accepted.

### Changed

- The development requirements accept `phil/media-bundle` 0.5, the minor version of its main branch, as well as 0.4.

## 0.1.2-alpha - 2026-12-02

### Changed

- The development requirements accept `phil/media-bundle` 0.3, the minor version of its main branch and no earlier one,
  so that the package installs on its own beside that bundle.
- The development requirements accept `phil/privacy-bundle` 0.4, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.

### Fixed

- The labels that follow a count (`reactions.count`, `reactions.names.others`) are ICU messages of the catalogue
  `phil_reactions+intl-icu`, given `{count}`: a count of 0 no longer makes the translator throw an
  `InvalidArgumentException`, which answered 500, and French puts 0 and a fraction in the singular, as its plural rules
  ask. A number is printed in the format of the locale (`1,000,000`, `1 000 000`). An application that overrides one of
  these keys moves it to its own `phil_reactions+intl-icu` catalogue, in ICU MessageFormat.

## 0.1.1-alpha - 2026-11-25

### Added

- `LiveRequestsTest`: the component through the requests of LiveComponent 3.8.1, which serves it under its name only,
  renders nothing of it on a 422 raised before its action, and answers a redirection without `X-Live-Url`.

### Changed

- The development requirements accept `phil/privacy-bundle` 0.3 and `phil/settings-bundle` 0.2, the minor versions of
  their main branches and no earlier one, so that the package installs on its own beside those bundles.
- Requires the latest minor of each dependency (`symfony/ux-live-component` 3.8.1, `doctrine/orm` 3.8, `doctrine/dbal`
  4.6, `twig/twig` 3.31, …), and of each development requirement (`doctrine/doctrine-bundle` 3.4,
  `symfony/dom-crawler` 8.2, `symfony/stimulus-bundle` 3.8, `twig/extra-bundle` 3.31): `symfony/ux-live-component`
  3.8.1 fixes CVE-2026-133774 and CVE-2026-133778.

### Security

- Requires `symfony/ux-live-component` 3.8.1 or later, which fixes the advisories of 2026-11-24: a batched request
  without an action that rendered a component past its `#[IsGranted]`, and a component of its own route still reached
  through `/_components`; `symfony/ux-twig-component` 3.8 or later beside it.
- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.1.0-alpha - 2026-11-20

### Added

- `Reaction`: a reaction of a member, named by a stable identifier, to a content, named by a `ResourceReference`,
  mapped as the table `phil_reaction` with one row per member, content and code, its moment `reacted_at` a
  `datetime_utc_immutable` column; changing the only one keeps the row;
  `Reaction::member()` refuses an identifier that contains `@`, without writing it in the message;
  `ReactionsException`, `InvalidReaction` and `AlreadyReacted`.
- `ReactionRepository`, whose `of()` gives a member's reactions to a content, oldest first;
  `DoctrineReactionRepository`, in plain queries on the connection, whose refused duplicate closes no entity manager,
  its moments written and read back in UTC; `InMemoryReactionRepository`, for tests, tagged `kernel.reset` and emptied
  between two requests. Counters, the codes a member chose and the first members to react are read
  for many contents at once.
- `ReactionDefinition` and `ReactionGroup`: a code, the translation key of a label, a Unicode emoji or an image with
  its replacement text, private or not, in the bar or in the picker. The port `ReactionSource`,
  `DeclaredReactionSource` for the two sources of the configuration, and `ReactionCatalog`, read once per request, the
  sources in the order the site lists, at most 128 reactions.
- `Audience` and `ReactionVisibility`: who sees the reactions, the counters and the names; the port
  `VisibilityPolicy`, `ConfiguredVisibility`, and `SettingsVisibility` when phil/settings-bundle is there.
- A private reaction has no public counter and no names: only the member who chose it sees it pressed.
- `Reactions`: `react()`, `withdraw()`, of one code or of all, and `eraseContent()`, stating the wanted state rather
  than toggling; the attribute `phil_reactions.react` asked about a `ReactionSubject`; the ports `ReactionAccess`,
  refused by `DenyingReactionAccess` without Security, `CurrentMember` and `ReactionThrottle`; `ReactionRefused`,
  `UnknownReaction` and `TooManyReactions`.
- `ReactionsPerMember` and the option `per_member`: one reaction per member and per content, which a new one
  replaces, or several up to a cap from 1 to 20, each code once; `ReactionLimitReached` beyond it, said in the live
  region and answered `409` by the plain form; a race past the cap keeps the oldest reactions; `ReactionPanel::$full`
  and a sentence after the bar once the cap is reached.
- `ReactionBoard`, `ReactionPanel`, `ReactionItem`, `PickerGroup` and `ReactorsLine`: what a viewer sees of a content,
  with `preload()` and the Twig function `reactions_preload` reading a page of contents in one query for each thing to
  know, kept for one request and reset between two requests of a worker; the port `MemberNames`, and `NoMemberNames`;
  the names of those who reacted written as one list in the language of the page by `format_list` of twig/intl-extra,
  whose extension the bundle registers when TwigExtraBundle does not.
- `ReactionsComponent`, the Live Component `PhilReactions`, whose buttons are those of a plain form; its props signed,
  its live region, its browser event that keeps two components of one content in step.
- `ReactionController` and `ReactionGuard`, with `config/routes.php`: the same reactions without JavaScript, by a POST
  whose address is signed and whose stateless CSRF token is checked; a page that says what stopped the reaction, with
  `Retry-After` when the member has to wait.
- `SymfonyThrottle` and the limiter `phil_reactions` of symfony/rate-limiter, 30 changes a minute per member by
  default.
- The Stimulus controllers `reactions`, keeping the focus of its own controls across a render, never taking it from
  another component of the same content, and refreshing the other components of a content, and `picker`, with its search
  by label without case or accent, the arrow keys, Home, End, Escape and a click elsewhere, both fetched lazily;
  `assets/styles/reactions.css`; their paths written in the `asset_mapper` extension when AssetMapperBundle is
  registered.
- `KitComponents` and `KitSubdirectoryPass`: the recipes `ReactionButton` and `ReactionPicker` of phil/ux-kit or
  phil/ux-kit-shadcn, called where the application installed them, from the components subdirectory of the Symfony UX
  Toolkit or the option `kit_subdirectory`.
- The events `ReactionAdded` and `ReactionRemoved`, identifiers only, also sent on the message bus with `messenger:
  true`.
- `ReactionsPrivacy`: a member's reactions in the export and the erasure of phil/privacy-bundle.
- The option `current_member`, required with Symfony Security, whose container is not built without it;
  `TokenCurrentMember`, named there by a site whose user identifiers are stable, refuses an identifier containing
  `@`.
- `MediaEmojiImages`, `PlainEmojiImages` and the port `EmojiImages`: the images of the site's emojis, by address or as
  media of phil/media-bundle, all asked at once and read with `MediaRepository::getMany()` in one query.
- `PhilReactionsBundle`, configured under `phil_reactions`; the translations in English and French; the benchmark of a
  page of 20 contents, read and drawn as a worker does.
