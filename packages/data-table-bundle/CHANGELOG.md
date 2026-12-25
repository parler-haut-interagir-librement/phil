# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/data-table-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

### Changed

- **Break.** The bundle requires `phil/ux-kit-bundle` 0.11, whose bundle is to be registered, and names the recipes with
  its `phil_ux_kit()`. The option `phil_data_table.kit_subdirectory`, the class `KitComponents` and
  `phil_data_table_kit()` are gone: write `phil_ux_kit.components.subdirectory` in place of the option, and
  `phil_ux_kit()` in place of `phil_data_table_kit()` in a template that replaces one of the bundle.
- The recipes the templates call are declared in `composer.json`: the kit logs those the application has not installed,
  with the commands that install them.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- With `phil_data_table.access` left to `null`, the voters of Symfony Security are asked, whatever the order the bundles
  are registered in: every attribute was refused, even with SecurityBundle. After the upgrade, the actions and the
  editable columns that name an attribute appear for those the voters grant it to; no option is to change.
- A selected row has an edge at 3:1, as in `phil/ux-css`, which stays where the system forces its colours: its fill
  alone stood too close to the page to say the selection (WCAG 1.4.11).
- The stylesheet read six tokens `phil/ux-css` does not declare, and so kept their light fallback in a dark page, where a
  selected row was light under a light text. It reads the declared ones: `--phil-color-brand-fill-quiet` and
  `--phil-color-brand-on-quiet` for a selected row, `--phil-color-neutral-border-loud`, `--phil-color-surface-raised`,
  `--phil-color-danger-on-quiet`, `--phil-space-sm` and `--phil-space-md`. An application that gave a value to
  `--phil-color-accent-soft`, `--phil-color-border-strong`, `--phil-color-surface-muted`, `--phil-color-danger`,
  `--phil-space-s` or `--phil-space-m` for this table gives it to these.
- The browser test measures the selected row in one script: the covers of its page, still loading between two, moved the
  cells and made it fail at times.

### Security

- Refuses `phil/data-table-export` before 0.2.1-alpha, its latest security release, when installed; earlier versions are
  no longer accepted.

## 0.2.1-alpha - 2026-12-22

### Changed

- The development requirements take `phil/settings-bundle` 0.4, the minor version published on 2026-12-18, and no
  earlier one.
- The button of a destructive action, and the one that confirms it, take the `danger` variant of the new Button of
  `phil/ux-kit-bundle`, which replaces `destructive`; the other confirmations take `primary`, which replaces `default`.
- `DoctrineDataSource::fetch()` reads its entities for display only: a change made to one of them is not stored. The
  rows an action receives, by `find()`, are changed as before.
- A test holds a page of `DoctrineDataSource` to its number of queries, so that no query is added for each row. The
  development requirements take `phil/dev-tools`, whose `QueryBudget` counts them.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-18

### Added

- `Column::enum()`, `Filter::enum()` and `Choices::of()` take a `choiceLabel` closure, which gives the translation key of
  each case of a backed enum instead of its name.

### Changed

- A sort is in PHP's `\SortDirection`, `Ascending` or `Descending`, declared on PHP 8.5 by `symfony/polyfill-php86`,
  now required: `Sort::$direction` and `TableBuilder::sortBy()` take it, and `DoctrineDataSource` gives it to
  `addOrderBy()` as Doctrine's ORM 3.7 asks, instead of `'ASC'` or `'DESC'`, which ORM 4.0 refuses. Replace
  `SortDirection::Asc` with `\SortDirection::Ascending` and `SortDirection::Desc` with `\SortDirection::Descending`.
- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.

### Removed

- `Application\Query\SortDirection`, replaced by PHP's `\SortDirection`.

### Security

- Requires `symfony/ux-twig-component` 3.9.1: the security release of Symfony UX of 2026-12-16 pairs it with the patched
  `symfony/ux-live-component`, which requires it, and earlier versions are no longer accepted.
  `symfony/ux-twig-component` has no advisory of its own; the advisories of `symfony/ux-live-component` it goes with:
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` and
  `CVE-2026-153407`.
- Refuses `symfony/security-core` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.

## 0.1.6-alpha - 2026-12-16

### Changed

- The development requirements accept `phil/settings-bundle` 0.3, the minor version its main branch opens, as well as
  0.2.
- The development requirements take `phil/data-table-export` 0.2, the minor version published on 2026-12-15, and no
  earlier one.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` and `symfony/validator` 8.2.2 and
  `symfony/ux-live-component` 3.9.1: the security releases of Symfony and Symfony UX of 2026-12-16 fix the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603`
  (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`; `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`,
  `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`;
  `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`; `symfony/ux-live-component`
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` and
  `CVE-2026-153407`; `symfony/validator` `CVE-2026-151738` (high).

## 0.1.5-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/stimulus-bundle`, `symfony/ux-live-component`, `symfony/ux-twig-component`), for its
  hardening of the requests the components answer; earlier versions are no longer accepted.

## 0.1.4-alpha - 2026-12-02

### Fixed

- Each plural of the catalogue `phil_data_table+intl-icu` (`table.confirm.question`, `table.pagination.range`) names the
  category `one` beside its exact `=1`, as the plural rules of English and French ask for whole numbers and as a
  translation tool looks for; the text of `=1` stays, and `one` takes the singular. The range of a single row reads “Row
  1 of 1”, “Ligne 1 sur 1”.

## 0.1.3-alpha - 2026-12-01

### Fixed

- The labels that follow a count (`table.results`, `table.confirm.question`, `table.pagination.range`) are ICU messages
  of the catalogue `phil_data_table+intl-icu`, given `{count}`: a count of 0 no longer makes the translator throw an
  `InvalidArgumentException`, which answered 500, and French puts 0 and a fraction in the singular, as its plural rules
  ask. A number is printed in the format of the locale (`1,000,000`, `1 000 000`). An application that overrides one of
  these keys moves it to its own `phil_data_table+intl-icu` catalogue, in ICU MessageFormat.

## 0.1.2-alpha - 2026-11-25

### Added

- `LiveRequestsTest`: the component through the requests of LiveComponent 3.8.1, which serves it under its name only,
  renders nothing of it on a 422 raised before its action, and answers a redirection without `X-Live-Url`.

### Security

- Requires `symfony/ux-live-component` 3.8.1 or later, which fixes the advisories of 2026-11-24: a batched request
  without an action that rendered a component past its `#[IsGranted]`, and a component of its own route still reached
  through `/_components`; `symfony/ux-twig-component` 3.8 or later beside it.
- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.1.1-alpha - 2026-11-24

### Changed

- The Node tests resolve `@hotwired/stimulus` to their stub with a synchronous hook given to `module.registerHooks()`,
  on the loading thread, instead of `module.register()`, which Node deprecates (DEP0205).
- The development requirements accept `phil/settings-bundle` 0.2, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- Requires the latest minor of each dependency (`symfony/ux-live-component` 3.8.1, `twig/twig` 3.31,
  `symfony/ux-twig-component` 3.8, `symfony/translation-contracts` 3.8), and of each development requirement
  (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `symfony/dom-crawler` 8.2, `symfony/stimulus-bundle` 3.8):
  `symfony/ux-live-component` 3.8.1 fixes CVE-2026-133774 and CVE-2026-133778. The window of a page given to the
  paginator starts at zero or later and holds one row or more.

### Security

- The seal of a table's context was the HMAC under the secret itself, `%kernel.secret%` by default, which other
  bundles keyed their own hashes with. `TableGuard` derives its key by HKDF-SHA256 under `phil_data_table.table_guard`
  (`TableGuard::USAGE`). A page opened before the update asks to be reloaded.

## 0.1.0-alpha - 2026-11-14

### Added

- A table declared in PHP: the port `DataTable`, `TableBuilder` and `TableDefinition`; `Column` for text, numbers, dates,
  enums, booleans, links and Twig blocks, a block drawn by a `Twig\BlockChain` of the application's `cell_themes` then
  the column's own template (`CellBlocks`, `phil_data_table_cell()`); labels by translation key, a sort by default,
  page sizes up to 500 and the furthest offset a page starts from. A table is built each time it is opened, and a
  mistake in its declaration shows at the first render with `InvalidDefinition`.
- The port `DataSource`, which returns a `ResultPage` from a typed `TableQuery`, with `InMemoryDataSource` and
  `DoctrineDataSource`. The Doctrine adapter only knows the fields of its allow-list, binds every value, escapes the
  wildcards of a text filter, works on a copy of its QueryBuilder and reads a page through the ORM's `OffsetPaginator`
  and a `Window`. Sorts end on the identifier, so rows that tie keep their place between two pages. An offset is
  bounded by the table's `maxOffset`.
- `Filter` for text, enums, date ranges and booleans, and `StateResolver`, which checks every value of the address
  against the table's declaration before it reaches a query.
- `TableViews`: the table laid out for a template, translated and formatted for the locale, with `TableLinks` for the
  addresses of its states and the page numbers around the current one.
- The Live Component `PhilDataTable:Table`: its state in the address through `url` LiveProps, under a prefix when a page
  holds several tables; the other parameters of the page kept in its links; every control a plain link or a plain form
  that works the same without JavaScript.
- `Action` on a row, on a selection or both, asking its voter attribute on each row at every call and a confirmation
  unless told otherwise, in a native `<dialog>` drawn open — in the page without JavaScript, modal with it, dismissed
  by Escape, the focus back on the button that asked —; `TableOperations` reads the rows again from the table's own
  data source, so an identifier outside it does nothing. `ActionRefused` says why an action stopped.
- Inline editing by column with `Editing`: the voter asked again, the value typed by its column and checked by Symfony
  Validator, conflicts by the row's version or `EditConflict`, what stops the edit announced and tied to its control, and
  a notice in the live region when the row being edited is no longer on the page.
- `TableGuard`: the stateless CSRF token `phil_data_table` on every change and the seal of the context a plain form
  carries; `TableController` and `config/routes.php` for the changes of a browser without JavaScript, with a page back
  to a path of the site only; `CsrfProtectionPass`.
- The port `TableAccess`, answered by Symfony Security when it is there and refusing every attribute otherwise.
- The port `TablePreferences` for the columns and the page size a user keeps: nothing stored by default,
  `SettingsTablePreferences` when phil/settings-bundle is there, which logs a warning, with the table and the length,
  when choices longer than 2,000 characters are not kept.
- The export of a table that offers it with `exportable()`: its filtered and sorted rows, page by page, in its visible
  columns, as CSV or XLSX through phil/data-table-export when it is installed; `ExportRows`, `TableExports`, the route
  `phil_data_table_export` and `TableExportController`, which asks the seal, the voters and the most rows before it
  writes anything.
- Accessibility: a real `<table>` with its `<caption>`, `scope`, `aria-sort`, buttons in its headings, the result count
  in a live region, the pagination as a labelled `nav`, Enter and Escape in a cell, and the Stimulus controller `table`
  that gives the focus back after a re-render.
- The buttons drawn with the Button recipe of the PHIL UX kit, named by `phil_data_table_kit()` after the subdirectory
  of the Symfony UX Toolkit or `kit_subdirectory` (`KitComponents`, `KitSubdirectoryPass`, `DataTableExtension`); the
  fields of the filters given to Live Component under every key, so that typing in a filter sets its value.
- The stylesheet `data-table.css`, on the tokens of PHIL UX with values of its own, without inline styles: in a narrow
  container the rows are stacked under the headings of `data-label`, and the roles of the template keep them a table;
  the dialog of an action and the visually hidden text of its own.
- Translations in English and French.
- The browser suite under Panther: filters, columns, sort, focus and the dialog in Chrome, run apart, and skipped when
  its Stimulus is not installed.
- The Flex recipe in `recipe/0.1`: the bundle registered, `config/packages/phil_data_table.yaml` with no cell theme and
  `config/routes/phil_data_table.yaml` with the routes of plain forms and of the export.
