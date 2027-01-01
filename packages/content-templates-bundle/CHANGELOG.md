# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/content-templates-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.4-alpha.

### Changed

- The development requirements accept `phil/helpdesk-bundle` 0.6, the minor version its main branch opens, as well as
  0.5.

## 0.1.3-alpha - 2026-12-29

### Changed

- Requires `phil/content-templates` 0.1.1, and no earlier one.

### Fixed

- A template moved to another container or another purpose is no longer the default of the one it left, even if it comes
  back.
- The preview of a template carries the language of the text it shows (`lang`), for screen readers.

### Security

- Refuses `phil/moderation-bundle` before 0.6.0-alpha when installed, where MySQL let a member out of the sandbox with
  another; earlier versions are no longer accepted.
- Refuses `phil/helpdesk-bundle` before 0.5.0-alpha, its latest security release, when installed; earlier versions are
  no longer accepted.

## 0.1.2-alpha - 2026-12-26

### Changed

- The development requirements take `phil/conversation-bundle` 0.3, its latest security release, and no earlier one.

### Security

- Refuses `phil/helpdesk-bundle` before 0.4.0-alpha, its latest security release, when installed; earlier versions are
  no longer accepted.

## 0.1.1-alpha - 2026-12-22

### Changed

- The development requirements take `phil/helpdesk-bundle` 0.3, the minor version released with it, and no earlier one.
- The development requirements take `phil/moderation-bundle` 0.5, the minor version released with it, and no earlier
  one.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-18

### Added

- `PhilContentTemplatesBundle` and its configuration `phil_content_templates`: `TemplateLibrary` and `TemplateRenderer`
  as services on the application's clock, the store `doctrine` or `memory`, the connection.
- `DbalTemplateStore`: the templates and their defaults in two tables of Doctrine DBAL, each row checked again by
  `Template::of()` when read; `ContentTemplateTables` and `ContentTemplatesSchemaListener`, which adds them to the
  schema of their connection, `utf8mb4_bin` on MySQL.
- `ChooseController`: the page that lists the templates offered for a purpose in a container, side by side with the
  preview of the one selected — the default at first —, its fields with their prompts and its guiding questions, behind
  the voter's `PHIL_CONTENT_TEMPLATES_CHOOSE`, with a link to the application's `use_route`; English and French.
- `TemplateCannedReplies`: the canned replies of `phil/helpdesk-bundle`, drawn from the support replies of the queue
  `helpdesk-queue:<queue>` then the global ones, in plain text and without a required field, with the variables
  `ticket.queue` and `ticket.status`; registered when that bundle is, named by its `canned_reply_source`.
- `TemplateModerationReplies`: the explanation of a statement of reasons of `phil/moderation-bundle`, written from the
  moderation replies of the role `moderation-role:<role>` then the global ones, in plain text, with the fields the
  moderator filled and the variables `reason`, `target.type` and `moderator.role`; registered when that bundle is.
- `replies.timezone`, the timezone of the dates in those replies.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
