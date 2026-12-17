# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/content-templates-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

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
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
