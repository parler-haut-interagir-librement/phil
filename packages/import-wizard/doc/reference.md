# Reference

## `Phil\ImportWizard\Profile`

| Type | Role |
|---|---|
| `ImportProfile` | An importable type: columns, natural key, rules, mapping, pivot, total; `withMapping()`, `toJson()`, `fromJson()`. |
| `Column` | A column: name, type, required, header, aliases, length, choices, reference, unknown marks; `read()` and `parse()` read a cell, `isUnknown()`. |
| `ColumnType` | `Text`, `Integer`, `Decimal`, `Boolean`, `Date`, `Email`; `parse()`, `text()`. |
| `Reference` | The type whose natural key a column holds. |
| `ColumnMapping` | Which header fills which column; `guess()`, `completedFor()`, `with()`, `without()`, `resolve()`. |
| `Pivot` | The groups and fields of a file with a column per group and field; `apply()`. |
| `Total` | The whole-number column a total row declares, and the label of that row. |
| `HeaderName` | Internal: a header folded for comparison. |
| `ProfileData` | Internal: the typed fields of a serialised profile. |

## `Phil\ImportWizard\Csv`

| Type | Role |
|---|---|
| `CsvRowSource` | The rows of a CSV text or file, read within limits, the header first. |
| `CsvReader` | The RFC 4180 reader, each record with its physical line. |
| `CsvDialect` | Delimiter, quote, encoding, byte order mark, formula guard; `detect()`. |
| `CsvWriter` | Writes rows as CSV, formulas guarded. |

## `Phil\ImportWizard\Source`

| Type | Role |
|---|---|
| `SourceRow` | A record: its physical line, its cells, whether it is malformed, its origin; `isBlank()`. |
| `SourceLimits` | The bytes, rows and cells a file may have. |
| `RowOrigin` | Where a row of a combined source comes from: line, file, group; `describe()`. |
| `StackedRowSource` | Several files read as one, their headers united. |
| `SourceFile` | A file of a stacked source: name, rows, the cells each row receives. |
| `PivotedRowSource` | A source with a column per group and field, read as a row per group. |

## `Phil\ImportWizard\Spreadsheet`

| Type | Role |
|---|---|
| `SpreadsheetRowSource` | A sheet of an XLSX or ODS workbook, read by `phil/spreadsheet`, a suggested package; `xlsx()`. |

## `Phil\ImportWizard\Plan`

| Type | Role |
|---|---|
| `ImportPlanner` | The dry run: plans a source with a profile and a lookup. |
| `ImportPlan` | The rows to write in order, the rejections, the mapping, the new and gone headers, the total, the fingerprint; `preview()`, `unchanged()`, `describe()`. |
| `PlannedRow` | A row to write: line, action, key, values, `dependsOn`, cells, changes, unknown columns, origin; `has()`, `value()`. |
| `TotalCheck` | The total a file declares against the sum of the rows written; `difference()`, `matches()`. |
| `FieldChange` | A field an update changes: column, before, after, as text. |
| `NewColumn` | A header the mapping replayed does not name: header, position, column guessed, first values. |
| `RowRejection` | A refused row: line, cells, errors, origin. |
| `TotalRows` | Internal: the total rows of one dry run. |
| `CellError` | Why a cell or a row is refused: column, reason, detail, related line; `message()`. |
| `Reason` | The codes of the refusals; `message()`. |
| `RowAction` | `Create`, `Update`, `Refuse`. |
| `PreviewLine` | A line of the preview: line, action, errors, changes, unknown columns, origin. |
| `NaturalKey` | The values that identify a record, as text; `toString()`, `equals()`. |
| `Planning` | Internal: the working state of one dry run. |

## `Phil\ImportWizard\Import`

| Type | Role |
|---|---|
| `Importer` | Writes a plan through its target, in batches, the fingerprint checked. |
| `Batch` | Rows written together: type, number, rows; `creates()`, `updates()`. |
| `ImportResult` | Records created and updated, batches, every rejection. |

## `Phil\ImportWizard\Output`

| Type | Role |
|---|---|
| `RejectedRowsFile` | The refused rows as a CSV file to correct and import again. |
| `TemplateFile` | The header-only template of a profile, and its file name. |

## `Phil\ImportWizard\Lms`

| Type | Role |
|---|---|
| `LmsProfiles` | The profiles of the people, the enrolments and the organisational units; `all()`. |

## `Phil\ImportWizard\Rule`

| Type | Role |
|---|---|
| `DateOrder` | An end date never before its start date. |

## `Phil\ImportWizard\Contract`

| Type | Role |
|---|---|
| `ImportTarget` | The writer of one type: `type()`, `write()`, and the lookup. |
| `KeyLookup` | Which natural keys of a type exist. |
| `CurrentValues` | Optional, on the lookup: the values the records hold, to show the fields each update changes. |
| `RowSource` | The header and the rows of a file. |
| `RowRule` | A check across the cells of a row, serialised with its profile. |

## `Phil\ImportWizard\Exception`

| Type | Role |
|---|---|
| `ImportWizardException` | Every exception of the library. |
| `SourceRefused` | A file refused whole. |
| `MappingIncomplete` | Required columns without a header; `columns`. |
| `InvalidProfile` | A profile, column, rule, dialect or limit that cannot be used, or serialised data of the wrong shape. |
| `PlanChanged` | A plan that is not the one previewed, or not of the target's type. |
