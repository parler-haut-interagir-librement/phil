# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/import-wizard` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Changed

- `doc/extension-points.md` tells how the handler of an import guards a message handled twice: a `redeliver_timeout`
  above the longest import, a lock of `symfony/lock` named after the import, and a mark of the imports done.
- `doc/extension-points.md` tells how to hand a long import to a Messenger worker: one message per import, the
  messages a target queues for its records dispatched by batches through `BatchDispatcher`, and several workers on a
  transport of their own rather than `messenger:consume --concurrency`.

## 0.2.0-alpha - 2026-12-08

### Security

- `CsvRowSource` no longer keeps the records of a file: it reads the text once to refuse it before any row is planned,
  then `rows()` reads the records again one at a time, through the new `CsvReader::read()`. A text of 4 MiB of short
  cells no longer reaches 137 MiB.
- `SourceLimits` bounds the cells of the whole file, `maxCells`, 500,000 by default, the header and blank lines
  counted: a file beyond it is refused whole with `SourceRefused`.
- An `email` cell is read by `phil/email-address` instead of PHP's `FILTER_VALIDATE_EMAIL`, as in the other PHIL
  packages: letters of any script before the @ are still read, and a domain in another script, `andré@exemple.québec`,
  is now read too; a quoted part before the @ and an IP address for a domain, which the filter let through, are refused.
  Requires `phil/email-address` 0.1.

### Changed

- The fingerprint of a plan covers the changes of its updates, so that a record edited since the preview makes the
  plan differ: a plan previewed with an earlier version is refused once with `PlanChanged`, then previewed again.
- The defaults of `SourceLimits` are 8 MiB, 20,000 rows after the header, 256 cells a row and 500,000 cells, instead
  of 20 MiB, 100,000 rows and 256 cells a row, so that the dry run of a file at the defaults peaks at about 80 MiB on
  PHP 8.5. `doc/formats.md` gives the memory measured and how to tighten or widen them; an application that reads
  larger files passes its own limits.

### Added

- The dry run shows what changed since the last file. `ImportPlan::$newColumns` lists, as `NewColumn`s, the headers the
  mapping replayed does not name — a column the supplier added —, each with the column guessed for it or null when it
  is ignored, and its first three distinct cells that are not blank; `ImportPlan::$goneHeaders` lists the headers the
  mapping replayed names that the file lacks, read by the new `ColumnMapping::absentFrom()`.
- `Contract\CurrentValues`, an optional port of the lookup: a target that implements it gives the values of the records
  the file updates, asked in chunks of 500 keys, and each update carries its `FieldChange`s — the column, the value
  before and after, as text — in `PlannedRow::$changes` and `PreviewLine::$changes`; `ImportPlan::unchanged()` counts
  the updates that change nothing.
- `doc/question-files.md`: the conventions the CSV files of the questions of quizzes and surveys share — one row per
  question by `question_id`, its type, lists separated by `|`, choices by position or `value = label`, the check of each
  row in the dry run, the bounds of each profile —, and the profiles of the packages that own them.

## 0.1.0-alpha - 2026-11-24

### Added

- `ImportProfile`, `Column`, `ColumnType` and `Reference`: the columns of an importable type — text, integer, decimal
  kept as text, yes or no in English and French, date `YYYY-MM-DD`, email in lower case —, required, length, choices
  and references, the natural key of one or more required columns, the rules across a row; serialised to an array or
  JSON and read back, refusing data of the wrong shape by field, JSON within 1 MiB and 16 levels.
- `ColumnMapping`: the mapping of the headers, guessed from each column's name, header and aliases, folded for case,
  accents and punctuation, adjusted header by header and kept in the profile to replay on the next file.
- `CsvRowSource`, `CsvReader`, `CsvDialect` and `SourceLimits`: CSV read as RFC 4180 writes it, the delimiter detected,
  UTF-8 or Windows-1252 or ISO-8859-1, the byte order mark dropped, each record with its physical line; 20 MiB, 100,000
  rows and 256 cells a row by default, a file beyond them or with a quote left open refused whole.
- `ImportPlanner` and `ImportPlan`: the dry run — create, update or refuse, row by row, by natural key —, every refused
  cell with its `Reason`, duplicate keys, references resolved in the file, above or below, or through the lookup in
  chunks of 500, cycles and references to refused rows refused, rows ordered parents first; `preview()` in the order of
  the file and a fingerprint of the plan.
- `Importer`, `Batch` and `ImportResult`: the plan written through the target in batches of 500 by default, never a row
  and the row it refers to in one batch, a row whose record of the file was refused never written, a plan that differs
  from the one previewed refused with `PlanChanged`.
- `RejectedRowsFile`, `TemplateFile` and `CsvWriter`: the refused rows as a CSV file with their line and errors, to
  correct and import again; the header-only template of a profile; cells a spreadsheet would run as formulas written
  after an apostrophe, dropped when read back.
- `LmsProfiles`: the CSV formats of the people, of their enrolments in courses and of the tree of organisational
  units, with their English and French headers.
- `DateOrder` and the ports `ImportTarget`, `KeyLookup`, `RowSource` and `RowRule`.
- The fuzz target of the CSV reader and the dry run, and the benchmark of reading, planning and writing.
- The documentation in `doc/`: installation, profiles, formats, the dry run, extension points, testing and reference.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
